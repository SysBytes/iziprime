<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Models\User;
use App\Services\Developer\ArtisanMaintenanceService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;

class DeveloperConsolePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-command-line';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Consola y Mantenimiento';

    protected static ?string $title = 'Consola de Mantenimiento en Producción';

    protected static ?string $slug = 'consola-sistema';

    protected static ?int $navigationSort = 8;

    protected static string $view = 'filament.admin.pages.developer-console-page';

    /**
     * @var array{
     *     task_key: string,
     *     cli: string,
     *     exit_code: int,
     *     duration_ms: int,
     *     output: string,
     *     ran_at: string
     * }|null
     */
    public ?array $lastExecution = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->isDeveloper();
    }

    public function executeTask(string $taskKey, ArtisanMaintenanceService $service): void
    {
        $developer = auth()->user();
        if (! $developer instanceof User) {
            return;
        }

        try {
            $result = $service->runTask($taskKey, $developer);
            $this->lastExecution = $result;

            if ($result['exit_code'] === 0) {
                Notification::make()
                    ->title("Ejecución completada ({$result['duration_ms']} ms)")
                    ->body($result['cli'])
                    ->icon('heroicon-o-check-circle')
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title("El comando finalizó con código {$result['exit_code']}")
                    ->body('Revisa el visor de salida de consola en la parte superior.')
                    ->warning()
                    ->send();
            }
        } catch (Throwable $exception) {
            $this->lastExecution = [
                'task_key' => $taskKey,
                'cli' => $taskKey,
                'exit_code' => 1,
                'duration_ms' => 0,
                'output' => $exception->getMessage(),
                'ran_at' => now()->format('d/m/Y H:i:s'),
            ];

            Notification::make()
                ->title('Error al ejecutar comando')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    public function confirmAndExecuteTaskAction(): Action
    {
        return Action::make('confirmAndExecuteTask')
            ->requiresConfirmation()
            ->modalHeading('Confirmar Ejecución en Base de Datos')
            ->modalDescription(static fn (array $arguments): string => 'Se ejecutará "' . ($arguments['cli'] ?? '') . '" sobre la base de datos activa. Te recomendamos generar un respaldo previo si subiste migraciones estructurales.')
            ->modalSubmitActionLabel('Ejecutar ahora')
            ->color('primary')
            ->action(function (array $arguments, ArtisanMaintenanceService $service): void {
                $taskKey = (string) ($arguments['taskKey'] ?? '');
                $this->executeTask($taskKey, $service);
            });
    }

    public function clearOutput(): void
    {
        $this->lastExecution = null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $service = app(ArtisanMaintenanceService::class);

        return [
            'diagnostics' => $service->diagnostics(),
            'catalog' => $service->catalog(),
        ];
    }
}
