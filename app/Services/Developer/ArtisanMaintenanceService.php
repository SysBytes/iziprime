<?php

declare(strict_types=1);

namespace App\Services\Developer;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

final class ArtisanMaintenanceService
{
    /**
     * Catálogo curado de procesos seguros para producción sin acceso a SSH/consola.
     *
     * @return array<string, list<array{
     *     key: string,
     *     title: string,
     *     cli: string,
     *     description: string,
     *     color: string,
     *     requires_confirmation: bool
     * }>>
     */
    public function catalog(): array
    {
        return [
            'Base de Datos y Despliegue' => [
                [
                    'key' => 'migrate_status',
                    'title' => 'Estado de Migraciones',
                    'cli' => 'php artisan migrate:status',
                    'description' => 'Consulta qué migraciones ya están aplicadas y cuáles están pendientes en MySQL.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'migrate_force',
                    'title' => 'Ejecutar Migraciones Pendientes',
                    'cli' => 'php artisan migrate --force',
                    'description' => 'Aplica de forma segura todas las migraciones nuevas en la base de datos de producción.',
                    'color' => 'primary',
                    'requires_confirmation' => true,
                ],
                [
                    'key' => 'storage_link',
                    'title' => 'Enlazar Carpeta Pública (Storage Link)',
                    'cli' => 'php artisan storage:link',
                    'description' => 'Crea el enlace simbólico public/storage hacia storage/app/public para servir archivos públicos.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'filament_assets',
                    'title' => 'Publicar Assets de Filament',
                    'cli' => 'php artisan filament:assets',
                    'description' => 'Actualiza CSS/JS compilados de Filament tras actualizar dependencias en el servidor.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
            ],
            'Optimización para Producción' => [
                [
                    'key' => 'optimize_all',
                    'title' => 'Optimizar Todo (Laravel + Filament)',
                    'cli' => 'php artisan optimize && php artisan filament:optimize',
                    'description' => 'Cachea configuración, rutas, vistas, eventos, componentes Filament e iconos para máximo rendimiento.',
                    'color' => 'success',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'config_cache',
                    'title' => 'Cachear Configuración',
                    'cli' => 'php artisan config:cache',
                    'description' => 'Compila todos los archivos de config/ y variables .env en un solo archivo rápido.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'route_cache',
                    'title' => 'Cachear Rutas',
                    'cli' => 'php artisan route:cache',
                    'description' => 'Acelera la resolución de todas las rutas web y de los paneles /backoffice y /portal.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'view_cache',
                    'title' => 'Precompilar Vistas Blade',
                    'cli' => 'php artisan view:cache',
                    'description' => 'Compila anticipadamente todas las plantillas Blade para evitar latencia en la primera visita.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'icons_cache',
                    'title' => 'Cachear Iconos Heroicons',
                    'cli' => 'php artisan icons:cache',
                    'description' => 'Genera el manifiesto de iconos SVG utilizado por los paneles de Filament.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
            ],
            'Limpieza de Caché y Archivos Temporales' => [
                [
                    'key' => 'optimize_clear_all',
                    'title' => 'Limpiar Todas las Cachés',
                    'cli' => 'php artisan optimize:clear && php artisan filament:optimize-clear',
                    'description' => 'Limpia de un solo paso caché de aplicación, configuración, rutas, vistas, eventos y componentes Filament.',
                    'color' => 'warning',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'cache_clear',
                    'title' => 'Limpiar Caché de Aplicación',
                    'cli' => 'php artisan cache:clear',
                    'description' => 'Vacía los datos almacenados en el driver de caché (incluyendo configuración operativa en memoria).',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'config_clear',
                    'title' => 'Limpiar Caché de Configuración',
                    'cli' => 'php artisan config:clear',
                    'description' => 'Elimina el archivo de configuración cacheado para recargar cambios recientes en .env.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'view_clear',
                    'title' => 'Limpiar Vistas Compiladas',
                    'cli' => 'php artisan view:clear',
                    'description' => 'Elimina las vistas Blade compiladas en storage/framework/views.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'clean_livewire_tmp',
                    'title' => 'Purgar Temporales de Carga (Livewire > 24h)',
                    'cli' => 'Limpieza storage/app/private/livewire-tmp',
                    'description' => 'Elimina archivos temporales huérfanos de cargas anteriores con más de 24 horas de antigüedad.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
                [
                    'key' => 'queue_restart',
                    'title' => 'Reiniciar Workers de Colas',
                    'cli' => 'php artisan queue:restart',
                    'description' => 'Envía señal de reinicio limpio a los workers de colas en segundo plano si están configurados.',
                    'color' => 'gray',
                    'requires_confirmation' => false,
                ],
            ],
        ];
    }

    /**
     * Diagnóstico rápido del entorno de ejecución y estado de cachés/migraciones.
     *
     * @return array{
     *     environment: string,
     *     debug_enabled: bool,
     *     php_version: string,
     *     laravel_version: string,
     *     config_cached: bool,
     *     routes_cached: bool,
     *     events_cached: bool,
     *     storage_linked: bool,
     *     pending_migrations: int
     * }
     */
    public function diagnostics(): array
    {
        $pendingMigrations = 0;

        try {
            $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
            $fileNames = array_map(
                static fn (string $path): string => pathinfo($path, PATHINFO_FILENAME),
                $migrationFiles,
            );

            if (Schema::hasTable('migrations')) {
                $ran = DB::table('migrations')->pluck('migration')->all();
                $pendingMigrations = count(array_diff($fileNames, $ran));
            } else {
                $pendingMigrations = count($fileNames);
            }
        } catch (Throwable) {
            $pendingMigrations = 0;
        }

        return [
            'environment' => (string) app()->environment(),
            'debug_enabled' => (bool) config('app.debug'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'config_cached' => app()->configurationIsCached(),
            'routes_cached' => app()->routesAreCached(),
            'events_cached' => app()->eventsAreCached(),
            'storage_linked' => file_exists(public_path('storage')),
            'pending_migrations' => $pendingMigrations,
        ];
    }

    /**
     * Ejecuta una tarea de mantenimiento de la lista blanca y captura su salida completa.
     *
     * @return array{
     *     task_key: string,
     *     cli: string,
     *     exit_code: int,
     *     duration_ms: int,
     *     output: string,
     *     ran_at: string
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function runTask(string $taskKey, User $developer): array
    {
        $this->authorizeDeveloper($developer);

        $startedAt = hrtime(true);
        $outputs = [];
        $exitCode = 0;
        $cliLabel = $this->findTaskCliLabel($taskKey);

        if ($cliLabel === null) {
            throw ValidationException::withMessages([
                'task' => 'El proceso solicitado no forma parte del catálogo autorizado.',
            ]);
        }

        switch ($taskKey) {
            case 'migrate_status':
                [$exitCode, $out] = $this->callArtisan('migrate:status', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'migrate_force':
                [$exitCode, $out] = $this->callArtisan('migrate', ['--force' => true, '--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'storage_link':
                [$exitCode, $out] = $this->callArtisan('storage:link', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'filament_assets':
                [$exitCode, $out] = $this->callArtisan('filament:assets', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'optimize_all':
                [$code1, $out1] = $this->callArtisan('optimize', ['--no-interaction' => true]);
                [$code2, $out2] = $this->callArtisan('filament:optimize', ['--no-interaction' => true]);
                $exitCode = $code1 !== 0 ? $code1 : $code2;
                $outputs[] = ">>> php artisan optimize\n{$out1}";
                $outputs[] = ">>> php artisan filament:optimize\n{$out2}";
                break;

            case 'config_cache':
                [$exitCode, $out] = $this->callArtisan('config:cache', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'route_cache':
                [$exitCode, $out] = $this->callArtisan('route:cache', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'view_cache':
                [$exitCode, $out] = $this->callArtisan('view:cache', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'icons_cache':
                [$exitCode, $out] = $this->callArtisan('icons:cache', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'optimize_clear_all':
                [$code1, $out1] = $this->callArtisan('optimize:clear', ['--no-interaction' => true]);
                [$code2, $out2] = $this->callArtisan('filament:optimize-clear', ['--no-interaction' => true]);
                $exitCode = $code1 !== 0 ? $code1 : $code2;
                $outputs[] = ">>> php artisan optimize:clear\n{$out1}";
                $outputs[] = ">>> php artisan filament:optimize-clear\n{$out2}";
                break;

            case 'cache_clear':
                [$exitCode, $out] = $this->callArtisan('cache:clear', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'config_clear':
                [$exitCode, $out] = $this->callArtisan('config:clear', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'view_clear':
                [$exitCode, $out] = $this->callArtisan('view:clear', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;

            case 'clean_livewire_tmp':
                $deletedCount = $this->purgeStaleLivewireTmp();
                $outputs[] = "Se eliminaron {$deletedCount} archivo(s) temporal(es) con más de 24 horas en storage/app/private/livewire-tmp.";
                break;

            case 'queue_restart':
                [$exitCode, $out] = $this->callArtisan('queue:restart', ['--no-interaction' => true]);
                $outputs[] = $out;
                break;
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        $combinedOutput = trim(implode("\n\n", array_filter($outputs, static fn (string $s): bool => trim($s) !== '')));

        return [
            'task_key' => $taskKey,
            'cli' => $cliLabel,
            'exit_code' => $exitCode,
            'duration_ms' => $durationMs,
            'output' => $combinedOutput !== '' ? $combinedOutput : 'Comando ejecutado correctamente (sin salida adicional).',
            'ran_at' => now()->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeDeveloper(User $user): void
    {
        if (! $user->is_active || ! $user->isDeveloper()) {
            throw new AuthorizationException('Esta sección es exclusiva para el super usuario Developer.');
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{0: int, 1: string}
     */
    private function callArtisan(string $command, array $parameters = []): array
    {
        $code = Artisan::call($command, $parameters);
        $output = trim(Artisan::output());

        return [$code, $output];
    }

    private function purgeStaleLivewireTmp(): int
    {
        $tmpDir = storage_path('app/private/livewire-tmp');
        if (! File::isDirectory($tmpDir)) {
            return 0;
        }

        $cutoff = now()->subHours(24)->getTimestamp();
        $deleted = 0;

        /** @var SplFileInfo $file */
        foreach (File::files($tmpDir) as $file) {
            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
                $deleted++;
            }
        }

        return $deleted;
    }

    private function findTaskCliLabel(string $taskKey): ?string
    {
        foreach ($this->catalog() as $tasks) {
            foreach ($tasks as $task) {
                if ($task['key'] === $taskKey) {
                    return $task['cli'];
                }
            }
        }

        return null;
    }
}
