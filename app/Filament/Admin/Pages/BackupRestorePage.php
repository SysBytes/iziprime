<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Models\User;
use App\Services\Developer\SystemBackupService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupRestorePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-circle-stack';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Respaldos y Restauración';

    protected static ?string $title = 'Respaldos y Restauración del Sistema';

    protected static ?string $slug = 'respaldos';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'filament.admin.pages.backup-restore-page';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->isDeveloper();
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('create_backup')
                ->label('Crear Respaldo Ahora')
                ->icon('heroicon-o-arrow-down-on-square-stack')
                ->color('primary')
                ->modalHeading('Generar Nuevo Respaldo')
                ->modalDescription('El respaldo se generará en formato .zip usando PHP nativo (sin depender de mysqldump en el servidor).')
                ->modalSubmitActionLabel('Generar respaldo')
                ->form([
                    Forms\Components\Radio::make('type')
                        ->label('Contenido del Respaldo')
                        ->options([
                            'full' => 'Completo (Base de Datos MySQL + Archivos Cargados)',
                            'database' => 'Solo Base de Datos MySQL (database.sql)',
                            'files' => 'Solo Archivos Cargados (storage/app/public y private)',
                        ])
                        ->default('full')
                        ->required(),

                    Forms\Components\TextInput::make('note')
                        ->label('Nota o Etiqueta (Opcional)')
                        ->maxLength(140)
                        ->placeholder('Ej: Antes de actualizar tarifas o migrar versión'),
                ])
                ->action(function (array $data, SystemBackupService $backupService): void {
                    $developer = auth()->user();
                    if (! $developer instanceof User) {
                        return;
                    }

                    try {
                        $result = $backupService->createBackup(
                            type: (string) ($data['type'] ?? 'full'),
                            developer: $developer,
                            note: isset($data['note']) ? (string) $data['note'] : null,
                        );

                        Notification::make()
                            ->title("Respaldo creado · {$result['filename']}")
                            ->body("Tamaño: {$result['size_human']} · {$result['tables_count']} tabla(s) · {$result['files_count']} archivo(s).")
                            ->icon('heroicon-o-check-circle')
                            ->success()
                            ->duration(7000)
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('No fue posible generar el respaldo')
                            ->body($exception->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();
                    }
                }),

            Action::make('upload_backup')
                ->label('Subir Respaldo (.zip)')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Subir Archivo de Respaldo Externo (.zip)')
                ->modalDescription('Carga un respaldo .zip generado previamente por IZIPrime para dejarlo disponible para restauración.')
                ->modalSubmitActionLabel('Subir respaldo')
                ->form([
                    Forms\Components\FileUpload::make('backup_zip')
                        ->label('Archivo ZIP de Respaldo')
                        ->disk('local')
                        ->directory('livewire-tmp')
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                        ->maxSize(102400)
                        ->required(),
                ])
                ->action(function (array $data, SystemBackupService $backupService): void {
                    $developer = auth()->user();
                    if (! $developer instanceof User) {
                        return;
                    }

                    $storedRelative = (string) ($data['backup_zip'] ?? '');
                    $absolutePath = Storage::disk('local')->path($storedRelative);

                    try {
                        $uploaded = new UploadedFile(
                            path: $absolutePath,
                            originalName: basename($storedRelative),
                            mimeType: 'application/zip',
                            error: null,
                            test: true,
                        );

                        $savedName = $backupService->importUploadedBackup($uploaded, $developer);

                        Notification::make()
                            ->title('Respaldo importado correctamente')
                            ->body("Disponible como {$savedName}.")
                            ->success()
                            ->send();
                    } catch (ValidationException|AuthorizationException $exception) {
                        $msg = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('Archivo de respaldo no válido')
                            ->body($msg)
                            ->danger()
                            ->persistent()
                            ->send();
                    } finally {
                        if ($storedRelative !== '' && Storage::disk('local')->exists($storedRelative)) {
                            Storage::disk('local')->delete($storedRelative);
                        }
                    }
                }),
        ];
    }

    public function downloadBackup(string $filename, SystemBackupService $backupService): ?BinaryFileResponse
    {
        $developer = auth()->user();
        if (! $developer instanceof User) {
            return null;
        }

        try {
            $path = $backupService->resolveDownloadPath($filename, $developer);

            return response()->download($path, basename($path));
        } catch (ValidationException|AuthorizationException $exception) {
            Notification::make()
                ->title('No se pudo descargar el respaldo')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    public function restoreBackupAction(): Action
    {
        return Action::make('restoreBackup')
            ->modalHeading(static fn (array $arguments): string => 'Restaurar Respaldo · ' . ($arguments['filename'] ?? ''))
            ->modalDescription('Atención: restaurar la base de datos reemplazará las tablas y registros actuales por los del respaldo seleccionado. Tu usuario Developer actual se preservará automáticamente.')
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalSubmitActionLabel('Confirmar restauración')
            ->color('warning')
            ->form([
                Forms\Components\Radio::make('scope')
                    ->label('¿Qué deseas restaurar de este respaldo?')
                    ->options([
                        'auto' => 'Todo el contenido incluido en el respaldo (Base de Datos y/o Archivos)',
                        'database_only' => 'Únicamente la Base de Datos MySQL',
                        'files_only' => 'Únicamente los Archivos Cargados',
                    ])
                    ->default('auto')
                    ->required(),

                Forms\Components\Toggle::make('create_safety_backup')
                    ->label('Crear respaldo automático de seguridad antes de restaurar (Recomendado)')
                    ->default(true)
                    ->inline(false),
            ])
            ->action(function (array $data, array $arguments, SystemBackupService $backupService): void {
                $developer = auth()->user();
                if (! $developer instanceof User) {
                    return;
                }

                $filename = (string) ($arguments['filename'] ?? '');

                try {
                    $result = $backupService->restoreBackup(
                        filename: $filename,
                        scope: (string) ($data['scope'] ?? 'auto'),
                        developer: $developer,
                        createSafetyBackup: (bool) ($data['create_safety_backup'] ?? true),
                    );

                    $safetyText = $result['safety_backup'] !== null
                        ? " Respaldo previo guardado como {$result['safety_backup']}."
                        : '';

                    Notification::make()
                        ->title('Restauración completada con éxito')
                        ->body("Sentencias SQL ejecutadas: {$result['statements_executed']} · Archivos restaurados: {$result['files_restored']}.{$safetyText}")
                        ->icon('heroicon-o-check-circle')
                        ->success()
                        ->duration(9000)
                        ->send();
                } catch (ValidationException|AuthorizationException|Throwable $exception) {
                    $msg = $exception instanceof ValidationException
                        ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        : $exception->getMessage();

                    Notification::make()
                        ->title('Error durante la restauración')
                        ->body($msg)
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    public function deleteBackupAction(): Action
    {
        return Action::make('deleteBackup')
            ->requiresConfirmation()
            ->modalHeading(static fn (array $arguments): string => 'Eliminar Respaldo · ' . ($arguments['filename'] ?? ''))
            ->modalDescription('Esta acción eliminará permanentemente el archivo .zip del servidor.')
            ->modalSubmitActionLabel('Sí, eliminar')
            ->color('danger')
            ->action(function (array $arguments, SystemBackupService $backupService): void {
                $developer = auth()->user();
                if (! $developer instanceof User) {
                    return;
                }

                try {
                    $filename = (string) ($arguments['filename'] ?? '');
                    $backupService->deleteBackup($filename, $developer);

                    Notification::make()
                        ->title("Respaldo {$filename} eliminado")
                        ->success()
                        ->send();
                } catch (ValidationException|AuthorizationException $exception) {
                    Notification::make()
                        ->title('No se pudo eliminar')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $service = app(SystemBackupService::class);

        return [
            'metrics' => $service->overviewMetrics(),
            'backups' => $service->listBackups(),
        ];
    }
}
