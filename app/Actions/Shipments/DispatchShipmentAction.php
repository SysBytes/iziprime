<?php

declare(strict_types=1);

namespace App\Actions\Shipments;

use App\Enums\ConsolidationStatus;
use App\Enums\LiquidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;
use App\Models\Consolidation;
use App\Models\Liquidation;
use App\Models\Package;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Services\ShipmentTrackingService;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DispatchShipmentAction
{
    public function __construct(
        private readonly ShipmentTrackingService $trackingService,
    ) {}

    /**
     * Genera o asigna una nueva guía internacional/nacional de despacho hacia Colombia
     * vinculada a una consolidación o paquete liquidado, actualizando estados y registrando
     * el hito inicial de despacho dentro de `DB::transaction`.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        array $data,
        User $operator,
        bool $notify = true,
    ): Shipment {
        $this->trackingService->authorizeOperator($operator);

        $consolidationId = ! empty($data['consolidation_id']) ? (int) $data['consolidation_id'] : null;
        $packageId = ($consolidationId === null && ! empty($data['package_id'])) ? (int) $data['package_id'] : null;

        if ($consolidationId === null && $packageId === null) {
            throw ValidationException::withMessages([
                'consolidation_id' => 'Debes seleccionar una consolidación liquidada o un paquete liquidado para despachar.',
            ]);
        }

        $rawTracking = isset($data['tracking_number'])
            ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['tracking_number'])) ?? '')
            : '';
        $rawSecondary = isset($data['secondary_tracking_number']) && trim((string) $data['secondary_tracking_number']) !== ''
            ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['secondary_tracking_number'])) ?? '')
            : null;

        $statusValue = isset($data['status']) && $data['status'] instanceof ShipmentStatus
            ? $data['status']->value
            : (string) ($data['status'] ?? ShipmentStatus::Despachado->value);

        $normalized = [
            'consolidation_id' => $consolidationId,
            'package_id' => $packageId,
            'tracking_number' => $rawTracking !== '' ? $rawTracking : null,
            'carrier' => isset($data['carrier']) && trim((string) $data['carrier']) !== ''
                ? trim((string) $data['carrier'])
                : 'IZIPrime Air Cargo',
            'secondary_carrier' => isset($data['secondary_carrier']) && trim((string) $data['secondary_carrier']) !== ''
                ? trim((string) $data['secondary_carrier'])
                : null,
            'secondary_tracking_number' => $rawSecondary,
            'status' => $statusValue !== '' ? $statusValue : ShipmentStatus::Despachado->value,
            'is_reshipment' => (bool) ($data['is_reshipment'] ?? false),
            'reshipment_reason' => isset($data['reshipment_reason']) && trim((string) $data['reshipment_reason']) !== ''
                ? trim((string) $data['reshipment_reason'])
                : null,
            'recipient_name' => isset($data['recipient_name']) && trim((string) $data['recipient_name']) !== ''
                ? trim((string) $data['recipient_name'])
                : null,
            'recipient_phone' => isset($data['recipient_phone']) && trim((string) $data['recipient_phone']) !== ''
                ? trim((string) $data['recipient_phone'])
                : null,
            'destination_city_co' => isset($data['destination_city_co']) && trim((string) $data['destination_city_co']) !== ''
                ? trim((string) $data['destination_city_co'])
                : null,
            'destination_address_co' => isset($data['destination_address_co']) && trim((string) $data['destination_address_co']) !== ''
                ? trim((string) $data['destination_address_co'])
                : null,
            'estimated_delivery_at' => ! empty($data['estimated_delivery_at']) ? (string) $data['estimated_delivery_at'] : null,
            'dispatched_at' => ! empty($data['dispatched_at']) ? (string) $data['dispatched_at'] : null,
            'initial_location' => isset($data['initial_location']) && trim((string) $data['initial_location']) !== ''
                ? trim((string) $data['initial_location'])
                : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null,
        ];

        Validator::make($normalized, [
            'tracking_number' => ['nullable', 'string', 'min:4', 'max:100', 'regex:/^[A-Z0-9\-_]+$/'],
            'carrier' => ['nullable', 'string', 'max:80'],
            'secondary_carrier' => ['nullable', 'string', 'max:80'],
            'secondary_tracking_number' => ['nullable', 'string', 'min:4', 'max:100'],
            'status' => ['required', Rule::in(ShipmentStatus::values())],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'destination_city_co' => ['nullable', 'string', 'max:120'],
            'destination_address_co' => ['nullable', 'string', 'max:255'],
            'estimated_delivery_at' => ['nullable', 'date'],
        ])->validate();

        $initialStatus = ShipmentStatus::from($normalized['status']);

        $shipment = DB::transaction(function () use ($normalized, $operator, $initialStatus): Shipment {
            $consolidation = null;
            $singlePackage = null;
            $liquidation = null;
            $clientId = null;
            $originLocation = 'Bodega Miami, FL';

            if ($normalized['consolidation_id'] !== null) {
                /** @var Consolidation|null $consolidation */
                $consolidation = Consolidation::query()
                    ->with('warehouse')
                    ->lockForUpdate()
                    ->find($normalized['consolidation_id']);

                if (! $consolidation instanceof Consolidation) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => 'La consolidación seleccionada no existe.',
                    ]);
                }

                if (in_array($consolidation->status, [ConsolidationStatus::Despachada, ConsolidationStatus::Entregada], true)) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => "La consolidación {$consolidation->code} ya fue despachada anteriormente.",
                    ]);
                }

                if ($consolidation->status === ConsolidationStatus::Cancelada) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => "La consolidación {$consolidation->code} está cancelada y no puede despacharse.",
                    ]);
                }

                $alreadyDispatched = Shipment::query()
                    ->where('consolidation_id', $consolidation->getKey())
                    ->where('status', '!=', ShipmentStatus::Devuelto->value)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyDispatched) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => "La consolidación {$consolidation->code} ya cuenta con un despacho activo.",
                    ]);
                }

                $packages = Package::query()
                    ->where('consolidation_id', $consolidation->getKey())
                    ->lockForUpdate()
                    ->get();

                if ($packages->isEmpty()) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => "La consolidación {$consolidation->code} no tiene paquetes vinculados.",
                    ]);
                }

                foreach ($packages as $pkg) {
                    if (in_array($pkg->status, [LogisticsStatus::Despachado, LogisticsStatus::Entregado], true)) {
                        throw ValidationException::withMessages([
                            'consolidation_id' => "El paquete {$pkg->warehouse_code} ({$pkg->tracking_number}) ya figura como despachado.",
                        ]);
                    }
                }

                $liquidation = Liquidation::query()
                    ->where('consolidation_id', $consolidation->getKey())
                    ->where('status', '!=', LiquidationStatus::Anulada->value)
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if (! $liquidation instanceof Liquidation) {
                    throw ValidationException::withMessages([
                        'consolidation_id' => "La consolidación {$consolidation->code} debe tener una liquidación activa antes de despacharse.",
                    ]);
                }

                $clientId = (int) $consolidation->user_id;
                if ($consolidation->warehouse !== null) {
                    $originLocation = $consolidation->warehouse->locationLabel();
                }
            } else {
                /** @var Package|null $singlePackage */
                $singlePackage = Package::query()
                    ->with('warehouse')
                    ->lockForUpdate()
                    ->find($normalized['package_id']);

                if (! $singlePackage instanceof Package) {
                    throw ValidationException::withMessages([
                        'package_id' => 'El paquete seleccionado no existe.',
                    ]);
                }

                if ($singlePackage->user_id === null) {
                    throw ValidationException::withMessages([
                        'package_id' => 'El paquete no tiene un cliente asignado.',
                    ]);
                }

                if (in_array($singlePackage->status, [LogisticsStatus::Despachado, LogisticsStatus::Entregado], true)) {
                    throw ValidationException::withMessages([
                        'package_id' => "El paquete {$singlePackage->warehouse_code} ya fue despachado.",
                    ]);
                }

                $alreadyDispatched = Shipment::query()
                    ->where('package_id', $singlePackage->getKey())
                    ->where('status', '!=', ShipmentStatus::Devuelto->value)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyDispatched) {
                    throw ValidationException::withMessages([
                        'package_id' => "El paquete {$singlePackage->warehouse_code} ya cuenta con un despacho activo.",
                    ]);
                }

                $liquidation = Liquidation::query()
                    ->where(static function ($query) use ($singlePackage): void {
                        $query->where('package_id', $singlePackage->getKey());
                        if ($singlePackage->consolidation_id !== null) {
                            $query->orWhere('consolidation_id', $singlePackage->consolidation_id);
                        }
                    })
                    ->where('status', '!=', LiquidationStatus::Anulada->value)
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if (! $liquidation instanceof Liquidation) {
                    throw ValidationException::withMessages([
                        'package_id' => "El paquete {$singlePackage->warehouse_code} debe estar liquidado antes de despacharse.",
                    ]);
                }

                $clientId = (int) $singlePackage->user_id;
                if ($singlePackage->warehouse !== null) {
                    $originLocation = $singlePackage->warehouse->locationLabel();
                }
            }

            /** @var User|null $client */
            $client = User::query()->lockForUpdate()->find($clientId);
            if (! $client instanceof User || ! $client->isCliente()) {
                throw ValidationException::withMessages([
                    'consolidation_id' => 'El cliente propietario no es válido.',
                ]);
            }

            if ($normalized['tracking_number'] !== null) {
                $trackingCollision = Shipment::withTrashed()
                    ->where('tracking_number', $normalized['tracking_number'])
                    ->lockForUpdate()
                    ->exists();

                if ($trackingCollision) {
                    throw ValidationException::withMessages([
                        'tracking_number' => "La guía internacional {$normalized['tracking_number']} ya está asignada a otro despacho.",
                    ]);
                }

                $trackingNumber = $normalized['tracking_number'];
            } else {
                $trackingNumber = $this->trackingService->generateNextInternationalTracking();
            }

            $shipmentCode = $this->trackingService->generateNextShipmentCode();
            $dispatchedAt = $normalized['dispatched_at'] !== null
                ? Carbon::parse($normalized['dispatched_at'])
                : now();

            $resolvedRecipient = $normalized['recipient_name'] ?? $client->name;
            $resolvedPhone = $normalized['recipient_phone'] ?? $client->phone;
            $resolvedCity = $normalized['destination_city_co'] ?? $client->city_co;
            $resolvedAddress = $normalized['destination_address_co'] ?? $client->address_co;

            $shipment = Shipment::query()->create([
                'code' => $shipmentCode,
                'user_id' => $client->getKey(),
                'consolidation_id' => $consolidation?->getKey() ?? $singlePackage?->consolidation_id,
                'package_id' => $singlePackage?->getKey(),
                'liquidation_id' => $liquidation->getKey(),
                'created_by' => $operator->getKey(),
                'carrier' => $normalized['carrier'],
                'tracking_number' => $trackingNumber,
                'secondary_carrier' => $normalized['secondary_carrier'],
                'secondary_tracking_number' => $normalized['secondary_tracking_number'],
                'is_reshipment' => $normalized['is_reshipment'],
                'reshipment_reason' => $normalized['reshipment_reason'],
                'recipient_name' => $resolvedRecipient,
                'recipient_phone' => $resolvedPhone,
                'destination_address_co' => $resolvedAddress,
                'destination_city_co' => $resolvedCity,
                'status' => $initialStatus,
                'dispatched_at' => $initialStatus === ShipmentStatus::Pendiente ? null : $dispatchedAt,
                'estimated_delivery_at' => $normalized['estimated_delivery_at'],
                'delivered_at' => $initialStatus === ShipmentStatus::Entregado ? $dispatchedAt : null,
                'notes' => $normalized['notes'],
            ]);

            $this->trackingService->synchronizeRelatedEntitiesStatus($shipment, $initialStatus, $dispatchedAt);

            $destinationLabel = $resolvedCity ?: 'Colombia';
            $eventLocation = $normalized['initial_location']
                ?? ($initialStatus === ShipmentStatus::Entregado
                    ? "{$destinationLabel}, Colombia"
                    : $originLocation);

            $originRef = $consolidation !== null
                ? "Consolidación {$consolidation->code} ({$consolidation->total_packages} caja(s), {$consolidation->billable_weight_lb} lb)"
                : "Paquete {$singlePackage?->warehouse_code}";

            $defaultDescription = sprintf(
                'Despacho hacia %s registrado con guía %s (%s) · %s.',
                $destinationLabel,
                $trackingNumber,
                $normalized['carrier'] ?? 'IZIPrime Air Cargo',
                $originRef,
            );

            $eventDescription = $normalized['notes'] !== null
                ? "{$defaultDescription} Observación: {$normalized['notes']}"
                : $defaultDescription;

            ShipmentEvent::query()->create([
                'shipment_id' => $shipment->getKey(),
                'package_id' => $shipment->package_id,
                'consolidation_id' => $shipment->consolidation_id,
                'recorded_by' => $operator->getKey(),
                'status' => $this->trackingService->mapToLogisticsStatus($initialStatus),
                'tracking_number' => $shipment->tracking_number,
                'secondary_tracking_number' => $shipment->secondary_tracking_number,
                'carrier' => $shipment->carrier,
                'is_reshipment' => (bool) $shipment->is_reshipment,
                'location' => $eventLocation,
                'description' => $eventDescription,
                'metadata' => [
                    'source' => 'shipment_dispatch',
                    'shipment_code' => $shipment->code,
                    'shipment_status' => $initialStatus->value,
                    'shipment_status_label' => $initialStatus->label(),
                    'liquidation_code' => $liquidation->code,
                ],
                'is_public' => true,
                'occurred_at' => $dispatchedAt,
            ]);

            return $shipment;
        }, attempts: 5);

        if ($notify) {
            $destText = $shipment->destination_city_co ?: 'Colombia';
            Notification::make()
                ->title("Despacho {$shipment->code} generado")
                ->body("Guía {$shipment->tracking_number} con destino a {$destText}.")
                ->icon('heroicon-o-paper-airplane')
                ->success()
                ->duration(7000)
                ->send();
        }

        return $shipment;
    }
}
