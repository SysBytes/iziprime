<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LiquidationResource\Pages;

use App\Enums\LiquidationStatus;
use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\ConsolidationResource;
use App\Filament\Admin\Resources\LiquidationResource;
use App\Models\Liquidation;
use App\Models\User;
use App\Services\LogisticsCleanupService;
use App\Services\OperationalSettingsService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ViewLiquidation extends ViewRecord
{
    protected static string $resource = LiquidationResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_consolidation')
                ->label('Ver Consolidación')
                ->icon('heroicon-o-squares-plus')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof Liquidation
                    && $this->record->consolidation_id !== null
                    && app(OperationalSettingsService::class)->ownGuidesEnabled())
                ->url(fn (): string => ConsolidationResource::getUrl('view', [
                    'record' => $this->record->consolidation_id,
                ])),

            Actions\EditAction::make()
                ->label('Recalcular / Gestionar Pago')
                ->icon('heroicon-o-pencil-square')
                ->visible(fn (): bool => $this->record instanceof Liquidation && $this->record->status !== LiquidationStatus::Anulada),

            Actions\Action::make('cleanup_liquidation')
                ->label('Limpiar / Revertir Factura')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => $this->record instanceof Liquidation && $this->record->payment_status !== PaymentStatus::Pagado)
                ->modalHeading(fn (): string => "Limpiar / Revertir Factura · {$this->record->code}")
                ->modalSubmitActionLabel('Confirmar limpieza')
                ->form(LiquidationResource::cleanupModeFormSchema())
                ->action(function (array $data, Actions\Action $action): void {
                    $operator = auth()->user();

                    if (! $operator instanceof User || ! $this->record instanceof Liquidation) {
                        $action->halt();

                        return;
                    }

                    try {
                        $deletePackages = ($data['cleanup_mode'] ?? 'release_packages') === 'delete_packages';
                        $summary = app(LogisticsCleanupService::class)->cleanLiquidations(
                            liquidationIds: [(int) $this->record->getKey()],
                            operator: $operator,
                            deletePackages: $deletePackages,
                        );

                        LiquidationResource::sendCleanupNotification($summary);
                        $this->redirect(LiquidationResource::getUrl('index'));
                    } catch (ValidationException|AuthorizationException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('No se pudo limpiar la factura')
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
