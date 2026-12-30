<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ShipmentResource\Pages;

use App\Actions\Shipments\DispatchShipmentAction;
use App\Filament\Admin\Resources\ShipmentResource;
use App\Models\Consolidation;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateShipment extends CreateRecord
{
    protected static string $resource = ShipmentResource::class;

    protected static bool $canCreateAnother = false;

    protected function afterFill(): void
    {
        $consolidationId = (int) request()->query('consolidation_id', 0);
        if ($consolidationId <= 0) {
            return;
        }

        $consolidation = Consolidation::query()
            ->with(['user', 'warehouse', 'latestLiquidation'])
            ->find($consolidationId);

        if (! $consolidation instanceof Consolidation || $consolidation->user === null) {
            return;
        }

        $client = $consolidation->user;
        $snapshotCity = null;
        $snapshot = $consolidation->latestLiquidation?->calculation_snapshot;

        if (is_array($snapshot) && isset($snapshot['guides']) && is_array($snapshot['guides'])) {
            foreach ($snapshot['guides'] as $guide) {
                if (is_array($guide) && ! empty($guide['destination_city_co'])) {
                    $snapshotCity = (string) $guide['destination_city_co'];
                    break;
                }
            }
        }

        $currentState = $this->form->getRawState();
        $currentState['consolidation_id'] = $consolidation->getKey();
        $currentState['recipient_name'] = $client->name;
        $currentState['recipient_phone'] = (string) ($client->phone ?? '');
        $currentState['destination_city_co'] = (string) ($client->city_co ?: ($snapshotCity ?? ''));
        $currentState['destination_address_co'] = (string) ($client->address_co ?? '');

        if ($consolidation->warehouse !== null) {
            $currentState['initial_location'] = $consolidation->warehouse->locationLabel();
        }

        $this->form->fill($currentState);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            throw new RuntimeException('Sesión no válida.');
        }

        try {
            return app(DispatchShipmentAction::class)->execute(
                data: $data,
                operator: $operator,
                notify: true,
            );
        } catch (ValidationException $exception) {
            $firstMessage = collect($exception->errors())->flatten()->first()
                ?? 'Verifica los datos del despacho.';

            Notification::make()
                ->title('No se pudo generar el despacho')
                ->body((string) $firstMessage)
                ->danger()
                ->send();

            throw $exception;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
