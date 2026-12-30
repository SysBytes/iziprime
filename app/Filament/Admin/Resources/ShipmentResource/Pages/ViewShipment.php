<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ShipmentResource\Pages;

use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShipmentTrackingService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ViewShipment extends ViewRecord
{
    protected static string $resource = ShipmentResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('record_milestone')
                ->label('Cambiar Estado')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->modalHeading(fn (): string => "Cambiar Estado de Guía · {$this->record->tracking_number}")
                ->modalSubmitActionLabel('Guardar estado')
                ->fillForm(fn (): array => [
                    'status' => ShipmentResource::suggestNextStatus($this->record instanceof Shipment ? $this->record->status : null)->value,
                    'occurred_at' => now(),
                    'location' => '',
                    'secondary_tracking_number' => $this->record instanceof Shipment ? $this->record->secondary_tracking_number : null,
                    'secondary_carrier' => $this->record instanceof Shipment ? $this->record->secondary_carrier : null,
                    'description' => '',
                    'is_public' => true,
                ])
                ->form(ShipmentResource::milestoneFormSchema())
                ->action(function (array $data, Actions\Action $action): void {
                    $operator = auth()->user();

                    if (! $operator instanceof User || ! $this->record instanceof Shipment) {
                        $action->halt();

                        return;
                    }

                    try {
                        $event = app(ShipmentTrackingService::class)->recordMilestone($this->record, $operator, $data);
                        $this->record->refresh();
                        $statusLabel = $event->milestoneShipmentStatus()?->label() ?? 'Actualizado';

                        Notification::make()
                            ->title("Estado actualizado · {$this->record->tracking_number}")
                            ->body("Nuevo estado: {$statusLabel}.")
                            ->icon('heroicon-o-check-circle')
                            ->success()
                            ->send();
                    } catch (ValidationException|AuthorizationException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('Error al actualizar estado')
                            ->body($message)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),

            Actions\Action::make('mark_delivered')
                ->label('Marcar Entregado')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof Shipment && $this->record->status !== ShipmentStatus::Entregado)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => "Confirmar Entrega Final · {$this->record->tracking_number}")
                ->modalSubmitActionLabel('Confirmar entrega')
                ->action(function (Actions\Action $action): void {
                    $operator = auth()->user();

                    if (! $operator instanceof User || ! $this->record instanceof Shipment) {
                        $action->halt();

                        return;
                    }

                    try {
                        $dest = $this->record->destination_city_co ? "{$this->record->destination_city_co}, Colombia" : 'Colombia';
                        $recipient = $this->record->recipient_name ?? ($this->record->user?->name ?? 'el destinatario');

                        app(ShipmentTrackingService::class)->recordMilestone($this->record, $operator, [
                            'status' => ShipmentStatus::Entregado,
                            'occurred_at' => now(),
                            'location' => $dest,
                            'description' => "Envío entregado satisfactoriamente a {$recipient} en destino.",
                            'is_public' => true,
                        ]);

                        $this->record->refresh();

                        Notification::make()
                            ->title("Guía {$this->record->tracking_number} entregada")
                            ->icon('heroicon-o-check-badge')
                            ->success()
                            ->send();
                    } catch (ValidationException|AuthorizationException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('Error al confirmar entrega')
                            ->body($message)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),

            Actions\EditAction::make()
                ->label('Editar Despacho')
                ->icon('heroicon-o-pencil-square'),
        ];
    }
}
