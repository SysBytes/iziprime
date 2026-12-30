<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ConsolidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;
use App\Models\Consolidation;
use App\Models\GuideImportBatch;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ShipmentTrackingService
{
    public const string SHIPMENT_CODE_PREFIX = 'DSP';
    public const string TRACKING_PREFIX = 'IZPCO';
    public const int CODE_PAD_LENGTH = 5;

    private const string MYSQL_SHIPMENT_CODE_LOCK = 'iziprime_shipment_code_sequence';
    private const string MYSQL_SHIPMENT_TRACKING_LOCK = 'iziprime_shipment_tracking_sequence';
    private const int LOCK_TIMEOUT_SECONDS = 10;

    /**
     * Cambia el estado de una guía y registra su evento en `shipment_events` dentro de `DB::transaction`.
     * Únicamente `status` es obligatorio; ubicación, observación y guía secundaria son opcionales.
     *
     * @param  array{
     *     status: ShipmentStatus|string,
     *     location?: ?string,
     *     description?: ?string,
     *     occurred_at?: Carbon|string|null,
     *     secondary_carrier?: ?string,
     *     secondary_tracking_number?: ?string,
     *     is_reshipment?: bool,
     *     reshipment_reason?: ?string,
     *     is_public?: bool
     * }  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function recordMilestone(Shipment $shipment, User $operator, array $data): ShipmentEvent
    {
        $this->authorizeOperator($operator);

        $statusValue = $data['status'] instanceof ShipmentStatus
            ? $data['status']->value
            : (string) ($data['status'] ?? '');

        $normalized = [
            'status' => $statusValue,
            'location' => isset($data['location']) && trim((string) $data['location']) !== ''
                ? trim((string) $data['location'])
                : null,
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'occurred_at' => ! empty($data['occurred_at']) ? $data['occurred_at'] : now(),
            'secondary_carrier' => isset($data['secondary_carrier']) && trim((string) $data['secondary_carrier']) !== ''
                ? trim((string) $data['secondary_carrier'])
                : null,
            'secondary_tracking_number' => isset($data['secondary_tracking_number']) && trim((string) $data['secondary_tracking_number']) !== ''
                ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['secondary_tracking_number'])) ?? '')
                : null,
            'is_reshipment' => (bool) ($data['is_reshipment'] ?? false),
            'reshipment_reason' => isset($data['reshipment_reason']) && trim((string) $data['reshipment_reason']) !== ''
                ? trim((string) $data['reshipment_reason'])
                : null,
            'is_public' => array_key_exists('is_public', $data) ? (bool) $data['is_public'] : true,
        ];

        Validator::make($normalized, [
            'status' => ['required', Rule::in(ShipmentStatus::values())],
            'location' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'secondary_carrier' => ['nullable', 'string', 'max:80'],
            'secondary_tracking_number' => ['nullable', 'string', 'min:4', 'max:100'],
            'reshipment_reason' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $newShipmentStatus = ShipmentStatus::from($normalized['status']);
        $occurredAt = $normalized['occurred_at'] instanceof Carbon
            ? $normalized['occurred_at']
            : Carbon::parse((string) $normalized['occurred_at']);

        return DB::transaction(function () use ($shipment, $operator, $normalized, $newShipmentStatus, $occurredAt): ShipmentEvent {
            /** @var Shipment $lockedShipment */
            $lockedShipment = Shipment::query()
                ->lockForUpdate()
                ->findOrFail($shipment->getKey());

            $shipmentUpdates = [
                'status' => $newShipmentStatus,
            ];

            if ($normalized['secondary_carrier'] !== null) {
                $shipmentUpdates['secondary_carrier'] = $normalized['secondary_carrier'];
            }

            if ($normalized['secondary_tracking_number'] !== null) {
                $shipmentUpdates['secondary_tracking_number'] = $normalized['secondary_tracking_number'];
            }

            if ($normalized['is_reshipment'] || $newShipmentStatus === ShipmentStatus::Reenviado) {
                $shipmentUpdates['is_reshipment'] = true;
                if ($normalized['reshipment_reason'] !== null) {
                    $shipmentUpdates['reshipment_reason'] = $normalized['reshipment_reason'];
                }
            }

            if ($newShipmentStatus !== ShipmentStatus::Pendiente && $lockedShipment->dispatched_at === null) {
                $shipmentUpdates['dispatched_at'] = $occurredAt;
            }

            if ($newShipmentStatus === ShipmentStatus::Entregado) {
                $shipmentUpdates['delivered_at'] = $occurredAt;
            } elseif ($lockedShipment->delivered_at !== null) {
                $shipmentUpdates['delivered_at'] = null;
            }

            $lockedShipment->forceFill($shipmentUpdates)->save();

            $this->synchronizeRelatedEntitiesStatus($lockedShipment, $newShipmentStatus, $occurredAt);

            $logisticsStatus = $this->mapToLogisticsStatus($newShipmentStatus);
            $resolvedDescription = $normalized['description']
                ?? "{$newShipmentStatus->label()} — {$newShipmentStatus->description()}";

            return ShipmentEvent::query()->create([
                'shipment_id' => $lockedShipment->getKey(),
                'package_id' => $lockedShipment->package_id,
                'consolidation_id' => $lockedShipment->consolidation_id,
                'recorded_by' => $operator->getKey(),
                'status' => $logisticsStatus,
                'tracking_number' => $lockedShipment->tracking_number,
                'secondary_tracking_number' => $lockedShipment->secondary_tracking_number,
                'carrier' => $lockedShipment->secondary_carrier ?? $lockedShipment->carrier,
                'is_reshipment' => (bool) $lockedShipment->is_reshipment,
                'location' => $normalized['location'],
                'description' => $resolvedDescription,
                'metadata' => [
                    'source' => 'shipment_milestone',
                    'shipment_code' => $lockedShipment->code,
                    'shipment_status' => $newShipmentStatus->value,
                    'shipment_status_label' => $newShipmentStatus->label(),
                ],
                'is_public' => $normalized['is_public'],
                'occurred_at' => $occurredAt,
            ]);
        }, attempts: 5);
    }

    /**
     * Cambia el estado de múltiples guías en lote dentro de una sola `DB::transaction`.
     *
     * @param  list<int|string>  $shipmentIds
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function bulkChangeStatus(array $shipmentIds, User $operator, array $data): int
    {
        $this->authorizeOperator($operator);

        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $shipmentIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'shipments' => 'Selecciona al menos una guía para actualizar su estado.',
            ]);
        }

        return DB::transaction(function () use ($ids, $operator, $data): int {
            /** @var Collection<int, Shipment> $shipments */
            $shipments = Shipment::query()->whereIn('id', $ids)->lockForUpdate()->get();
            $updated = 0;

            foreach ($shipments as $shipment) {
                $this->recordMilestone($shipment, $operator, $data);
                $updated++;
            }

            return $updated;
        }, attempts: 5);
    }

    /**
     * Resuelve los IDs de guías que coinciden con un criterio de cambio en lote.
     *
     * @param  array<string, mixed>  $criteria
     * @return list<int>
     */
    public function resolveShipmentIdsForBatch(array $criteria, ?int $warehouseId = null): array
    {
        $mode = (string) ($criteria['selection_mode'] ?? 'current_status');

        if ($mode === 'import_batch') {
            $batchId = (int) ($criteria['import_batch_id'] ?? 0);
            if ($batchId <= 0) {
                return [];
            }

            $batch = GuideImportBatch::query()->find($batchId);
            if (! $batch instanceof GuideImportBatch || ! is_array($batch->imported_items)) {
                return [];
            }

            $codes = [];
            $trackings = [];

            foreach ($batch->imported_items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (isset($item['shipment_code']) && trim((string) $item['shipment_code']) !== '') {
                    $codes[] = trim((string) $item['shipment_code']);
                }
                if (isset($item['tracking_number']) && trim((string) $item['tracking_number']) !== '') {
                    $trackings[] = strtoupper(preg_replace('/\s+/', '', trim((string) $item['tracking_number'])) ?? '');
                }
            }

            $codes = array_values(array_unique($codes));
            $trackings = array_values(array_unique($trackings));

            if ($codes === [] && $trackings === []) {
                return [];
            }

            return Shipment::query()
                ->forWarehouse($warehouseId)
                ->where(static function ($query) use ($codes, $trackings): void {
                    if ($codes !== []) {
                        $query->orWhereIn('code', $codes);
                    }
                    if ($trackings !== []) {
                        $query->orWhereIn('tracking_number', $trackings);
                    }
                })
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        if ($mode === 'current_status') {
            $fromStatus = trim((string) ($criteria['from_status'] ?? ''));
            if ($fromStatus === '' || ! in_array($fromStatus, ShipmentStatus::values(), true)) {
                return [];
            }

            return Shipment::query()
                ->forWarehouse($warehouseId)
                ->where('status', $fromStatus)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        if ($mode === 'manual_guides') {
            $selectedIds = is_array($criteria['shipment_ids'] ?? null)
                ? array_values(array_unique(array_filter(
                    array_map(static fn (mixed $id): int => (int) $id, $criteria['shipment_ids']),
                    static fn (int $id): bool => $id > 0,
                )))
                : [];

            $rawText = (string) ($criteria['tracking_numbers_text'] ?? '');
            $parsedTrackings = [];
            if (trim($rawText) !== '') {
                $tokens = preg_split('/[\s,;]+/', $rawText) ?: [];
                foreach ($tokens as $token) {
                    $clean = strtoupper(trim($token));
                    if ($clean !== '') {
                        $parsedTrackings[] = $clean;
                    }
                }
                $parsedTrackings = array_values(array_unique($parsedTrackings));
            }

            if ($selectedIds === [] && $parsedTrackings === []) {
                return [];
            }

            return Shipment::query()
                ->forWarehouse($warehouseId)
                ->where(static function ($query) use ($selectedIds, $parsedTrackings): void {
                    if ($selectedIds !== []) {
                        $query->orWhereIn('id', $selectedIds);
                    }
                    if ($parsedTrackings !== []) {
                        $query->orWhereIn('tracking_number', $parsedTrackings);
                    }
                })
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }

    /**
     * Aplica un cambio de estado en lote usando un criterio (lote importado, estado actual o guías manuales).
     *
     * @param  array<string, mixed>  $criteria
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function bulkChangeStatusByCriteria(
        array $criteria,
        User $operator,
        array $data,
        ?int $warehouseId = null,
    ): int {
        $this->authorizeOperator($operator);

        $ids = $this->resolveShipmentIdsForBatch($criteria, $warehouseId);

        if ($ids === []) {
            throw ValidationException::withMessages([
                'batch' => 'No se encontraron guías que coincidan con el criterio seleccionado.',
            ]);
        }

        return $this->bulkChangeStatus($ids, $operator, $data);
    }

    /**
     * Actualiza una guía existente dentro de `DB::transaction`.
     * Solo `tracking_number` y `status` son obligatorios; los demás datos son opcionales.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateShipment(Shipment $shipment, User $operator, array $data): Shipment
    {
        $this->authorizeOperator($operator);

        $rawTracking = isset($data['tracking_number'])
            ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['tracking_number'])) ?? '')
            : '';
        $rawSecondary = isset($data['secondary_tracking_number']) && trim((string) $data['secondary_tracking_number']) !== ''
            ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['secondary_tracking_number'])) ?? '')
            : null;
        $statusValue = $data['status'] instanceof ShipmentStatus
            ? $data['status']->value
            : (string) ($data['status'] ?? $shipment->status?->value ?? ShipmentStatus::Despachado->value);

        $normalized = [
            'tracking_number' => $rawTracking,
            'carrier' => isset($data['carrier']) && trim((string) $data['carrier']) !== ''
                ? trim((string) $data['carrier'])
                : null,
            'secondary_carrier' => isset($data['secondary_carrier']) && trim((string) $data['secondary_carrier']) !== ''
                ? trim((string) $data['secondary_carrier'])
                : null,
            'secondary_tracking_number' => $rawSecondary,
            'status' => $statusValue,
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
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null,
        ];

        Validator::make($normalized, [
            'tracking_number' => [
                'required',
                'string',
                'min:4',
                'max:100',
                'regex:/^[A-Z0-9\-_]+$/',
                Rule::unique('shipments', 'tracking_number')->ignore($shipment->getKey()),
            ],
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

        $newStatus = ShipmentStatus::from($normalized['status']);

        return DB::transaction(function () use ($shipment, $operator, $normalized, $newStatus): Shipment {
            /** @var Shipment $lockedShipment */
            $lockedShipment = Shipment::query()
                ->lockForUpdate()
                ->findOrFail($shipment->getKey());

            $previousStatus = $lockedShipment->status;
            $previousSecondary = $lockedShipment->secondary_tracking_number;
            $now = now();

            $updates = $normalized;
            if ($newStatus === ShipmentStatus::Entregado && $lockedShipment->delivered_at === null) {
                $updates['delivered_at'] = $now;
            } elseif ($newStatus !== ShipmentStatus::Entregado && $lockedShipment->delivered_at !== null) {
                $updates['delivered_at'] = null;
            }
            if ($newStatus !== ShipmentStatus::Pendiente && $lockedShipment->dispatched_at === null) {
                $updates['dispatched_at'] = $now;
            }

            $lockedShipment->forceFill($updates)->save();

            if ($previousStatus !== $newStatus) {
                $this->synchronizeRelatedEntitiesStatus($lockedShipment, $newStatus, $now);
            }

            if ($previousStatus !== $newStatus || ($normalized['secondary_tracking_number'] !== null && $previousSecondary !== $normalized['secondary_tracking_number'])) {
                $detailParts = [];
                if ($previousStatus !== $newStatus) {
                    $detailParts[] = "Estado de la guía actualizado a {$newStatus->label()}";
                }
                if ($normalized['secondary_tracking_number'] !== null && $previousSecondary !== $normalized['secondary_tracking_number']) {
                    $carrierLabel = $normalized['secondary_carrier'] ?? 'Transportadora nacional';
                    $detailParts[] = "Guía nacional asignada: {$normalized['secondary_tracking_number']} ({$carrierLabel})";
                }

                ShipmentEvent::query()->create([
                    'shipment_id' => $lockedShipment->getKey(),
                    'package_id' => $lockedShipment->package_id,
                    'consolidation_id' => $lockedShipment->consolidation_id,
                    'recorded_by' => $operator->getKey(),
                    'status' => $this->mapToLogisticsStatus($newStatus),
                    'tracking_number' => $lockedShipment->tracking_number,
                    'secondary_tracking_number' => $lockedShipment->secondary_tracking_number,
                    'carrier' => $lockedShipment->secondary_carrier ?? $lockedShipment->carrier,
                    'is_reshipment' => (bool) $lockedShipment->is_reshipment,
                    'location' => ($newStatus === ShipmentStatus::Entregado && filled($lockedShipment->destination_city_co))
                        ? "{$lockedShipment->destination_city_co}, Colombia"
                        : null,
                    'description' => implode(' · ', $detailParts) . '.',
                    'metadata' => [
                        'source' => 'shipment_update',
                        'shipment_code' => $lockedShipment->code,
                        'shipment_status' => $newStatus->value,
                        'shipment_status_label' => $newStatus->label(),
                    ],
                    'is_public' => true,
                    'occurred_at' => $now,
                ]);
            }

            return $lockedShipment->fresh(['user', 'consolidation.packages', 'package', 'liquidation']) ?? $lockedShipment;
        }, attempts: 5);
    }

    /**
     * Genera el siguiente código interno secuencial de despacho (ej. DSP-00001).
     */
    public function generateNextShipmentCode(): string
    {
        return $this->generateSequentialCode(
            column: 'code',
            prefix: self::SHIPMENT_CODE_PREFIX,
            lockName: self::MYSQL_SHIPMENT_CODE_LOCK,
        );
    }

    /**
     * Genera una guía internacional única de IZIPrime hacia Colombia (ej. IZPCO-00001).
     */
    public function generateNextInternationalTracking(): string
    {
        return $this->generateSequentialCode(
            column: 'tracking_number',
            prefix: self::TRACKING_PREFIX,
            lockName: self::MYSQL_SHIPMENT_TRACKING_LOCK,
        );
    }

    public function mapToLogisticsStatus(ShipmentStatus $shipmentStatus): LogisticsStatus
    {
        return match ($shipmentStatus) {
            ShipmentStatus::Pendiente => LogisticsStatus::Consolidado,
            ShipmentStatus::Entregado => LogisticsStatus::Entregado,
            default => LogisticsStatus::Despachado,
        };
    }

    public function synchronizeRelatedEntitiesStatus(
        Shipment $shipment,
        ShipmentStatus $shipmentStatus,
        Carbon $timestamp,
    ): void {
        $isDelivered = $shipmentStatus === ShipmentStatus::Entregado;
        $isPending = $shipmentStatus === ShipmentStatus::Pendiente;

        $targetPackageStatus = $isDelivered
            ? LogisticsStatus::Entregado
            : ($isPending ? LogisticsStatus::Consolidado : LogisticsStatus::Despachado);

        // Si el despacho está vinculado a un paquete específico (ej. guía ControlBox), actualiza solo ese paquete
        if ($shipment->package_id !== null) {
            $packages = Package::query()
                ->whereKey($shipment->package_id)
                ->lockForUpdate()
                ->get();
        } elseif ($shipment->consolidation_id !== null) {
            $packages = Package::query()
                ->where('consolidation_id', $shipment->consolidation_id)
                ->lockForUpdate()
                ->get();
        } else {
            $packages = new Collection;
        }

        $prealertIds = [];

        foreach ($packages as $pkg) {
            $pkgUpdates = [
                'status' => $targetPackageStatus,
            ];

            if (! $isPending && $pkg->dispatched_at === null) {
                $pkgUpdates['dispatched_at'] = $timestamp;
            }
            if ($isDelivered) {
                $pkgUpdates['delivered_at'] = $timestamp;
            } elseif ($pkg->delivered_at !== null) {
                $pkgUpdates['delivered_at'] = null;
            }
            if (filled($shipment->secondary_tracking_number) && blank($pkg->secondary_tracking_number)) {
                $pkgUpdates['secondary_tracking_number'] = $shipment->secondary_tracking_number;
            }

            $pkg->forceFill($pkgUpdates)->save();

            if ($pkg->prealert_id !== null) {
                $prealertIds[] = (int) $pkg->prealert_id;
            }
        }

        $uniquePrealertIds = array_values(array_unique($prealertIds));
        if ($uniquePrealertIds !== []) {
            Prealert::query()
                ->whereIn('id', $uniquePrealertIds)
                ->update(['status' => $targetPackageStatus->value]);
        }

        if ($shipment->consolidation_id !== null) {
            /** @var Consolidation|null $consolidation */
            $consolidation = Consolidation::query()
                ->lockForUpdate()
                ->find($shipment->consolidation_id);

            if ($consolidation !== null) {
                $allPackagesDelivered = ! Package::query()
                    ->where('consolidation_id', $consolidation->getKey())
                    ->where('status', '!=', LogisticsStatus::Entregado->value)
                    ->exists();

                $anyPackageDispatchedOrDelivered = Package::query()
                    ->where('consolidation_id', $consolidation->getKey())
                    ->whereIn('status', [LogisticsStatus::Despachado->value, LogisticsStatus::Entregado->value])
                    ->exists();

                $newConStatus = $allPackagesDelivered
                    ? ConsolidationStatus::Entregada
                    : ($anyPackageDispatchedOrDelivered ? ConsolidationStatus::Despachada : ConsolidationStatus::Liquidada);

                $conUpdates = ['status' => $newConStatus];
                if ($anyPackageDispatchedOrDelivered && $consolidation->dispatched_at === null) {
                    $conUpdates['dispatched_at'] = $timestamp;
                }
                if ($allPackagesDelivered) {
                    $conUpdates['delivered_at'] = $timestamp;
                } elseif ($consolidation->delivered_at !== null) {
                    $conUpdates['delivered_at'] = null;
                }

                $consolidation->forceFill($conUpdates)->save();
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeOperator(User $operator): void
    {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden gestionar despachos y seguimiento.');
        }
    }

    private function generateSequentialCode(string $column, string $prefix, string $lockName): string
    {
        $connection = DB::connection();

        $compute = static function () use ($column, $prefix): string {
            $latestCode = Shipment::withTrashed()
                ->where($column, 'like', "{$prefix}-%")
                ->orderByRaw("LENGTH({$column}) DESC")
                ->orderByDesc($column)
                ->lockForUpdate()
                ->value($column);

            $nextNumber = 1;

            if (is_string($latestCode)) {
                $pattern = sprintf('/^%s-(\d+)$/', preg_quote($prefix, '/'));
                if (preg_match($pattern, $latestCode, $matches) === 1) {
                    $nextNumber = ((int) $matches[1]) + 1;
                }
            }

            do {
                $candidate = sprintf('%s-%0' . self::CODE_PAD_LENGTH . 'd', $prefix, $nextNumber);
                $exists = Shipment::withTrashed()->where($column, $candidate)->exists();
                $nextNumber++;
            } while ($exists);

            return $candidate;
        };

        if ($connection->getDriverName() !== 'mysql') {
            return $compute();
        }

        $acquired = $connection->selectOne(
            'SELECT GET_LOCK(?, ?) AS lock_acquired',
            [$lockName, self::LOCK_TIMEOUT_SECONDS],
        );

        if ((int) ($acquired->lock_acquired ?? 0) !== 1) {
            throw new RuntimeException("No fue posible adquirir el bloqueo secuencial para {$prefix}.");
        }

        try {
            return $compute();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS lock_released', [$lockName]);
        }
    }
}
