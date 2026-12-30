<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GuideImportBatchResource\Pages;

use App\Filament\Admin\Pages\ImportExternalGuidesPage;
use App\Filament\Admin\Resources\GuideImportBatchResource;
use App\Filament\Admin\Resources\LiquidationResource;
use App\Models\GuideImportBatch;
use App\Models\User;
use App\Services\LogisticsCleanupService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ViewGuideImportBatch extends ViewRecord
{
    protected static string $resource = GuideImportBatchResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('import_another')
                ->label('Importar Otro Archivo')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->url(ImportExternalGuidesPage::getUrl()),

            Actions\Action::make('rollback_batch')
                ->label('Revertir Lote Importado')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading(fn (): string => "Revertir Lote Importado · {$this->record->code}")
                ->modalDescription('Se limpiarán las facturas pendientes y consolidaciones generadas en este lote.')
                ->modalSubmitActionLabel('Confirmar reversión')
                ->form(GuideImportBatchResource::rollbackModeFormSchema())
                ->action(function (array $data, Actions\Action $action): void {
                    $operator = auth()->user();

                    if (! $operator instanceof User || ! $this->record instanceof GuideImportBatch) {
                        $action->halt();

                        return;
                    }

                    try {
                        $deletePackages = ($data['cleanup_mode'] ?? 'delete_packages') === 'delete_packages';
                        $summary = app(LogisticsCleanupService::class)->rollbackImportBatch(
                            batch: $this->record,
                            operator: $operator,
                            deletePackages: $deletePackages,
                        );

                        LiquidationResource::sendCleanupNotification($summary);
                        $this->redirect(GuideImportBatchResource::getUrl('index'));
                    } catch (ValidationException|AuthorizationException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('No se pudo revertir el lote')
                            ->body($message)
                            ->danger()
                            ->persistent()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
