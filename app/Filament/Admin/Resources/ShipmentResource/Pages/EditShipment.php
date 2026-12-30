<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ShipmentResource\Pages;

use App\Filament\Admin\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShipmentTrackingService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EditShipment extends EditRecord
{
    protected static string $resource = ShipmentResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Ver línea de tiempo')
                ->icon('heroicon-o-clock'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $operator = auth()->user();

        if (! $operator instanceof User || ! $record instanceof Shipment) {
            throw new RuntimeException('Operación no autorizada.');
        }

        try {
            return app(ShipmentTrackingService::class)->updateShipment($record, $operator, $data);
        } catch (ValidationException $exception) {
            $firstMessage = collect($exception->errors())->flatten()->first()
                ?? 'Revisa los datos del despacho.';

            Notification::make()
                ->title('Error al actualizar despacho')
                ->body((string) $firstMessage)
                ->danger()
                ->send();

            throw $exception;
        }
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Despacho actualizado y sincronizado correctamente';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
