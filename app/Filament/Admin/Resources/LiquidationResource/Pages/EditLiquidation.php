<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LiquidationResource\Pages;

use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\LiquidationResource;
use App\Models\Liquidation;
use App\Models\User;
use App\Services\LiquidationCalculatorService;
use App\Services\LogisticsCleanupService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EditLiquidation extends EditRecord
{
    protected static string $resource = LiquidationResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Ver auditoría')
                ->icon('heroicon-o-eye'),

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

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $operator = auth()->user();

        if (! $operator instanceof User || ! $record instanceof Liquidation) {
            throw new RuntimeException('Operación no autorizada.');
        }

        try {
            return app(LiquidationCalculatorService::class)->recalculateLiquidation($record, $operator, $data);
        } catch (ValidationException $exception) {
            $firstError = collect($exception->errors())->flatten()->first()
                ?? 'No se pudo recalcular la liquidación.';

            Notification::make()
                ->title('Validación de liquidación')
                ->body((string) $firstError)
                ->icon('heroicon-o-exclamation-circle')
                ->danger()
                ->send();

            throw $exception;
        }
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Liquidación recalculada y congelada correctamente';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
