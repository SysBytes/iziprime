<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ScanPackageResult;
use App\Enums\Carrier;
use App\Enums\LogisticsStatus;
use App\Enums\ScanOutcome;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PackageReceptionService
{
    public const string WAREHOUSE_PREFIX = 'WR';
    public const int WAREHOUSE_PAD_LENGTH = 5;

    private const string MYSQL_LOCK_NAME = 'iziprime_warehouse_code_sequence';
    private const int LOCK_TIMEOUT_SECONDS = 10;

    /**
     * Registra un paquete en bodega a partir de un código escaneado (código de barras o QR).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function receiveByScan(string $rawCode, User $operator, array $attributes = []): ScanPackageResult
    {
        $this->ensureAuthorizedOperator($operator);

        $validated = $this->validateScanInput($rawCode, $attributes);
        $code = $validated['code'];

        return DB::transaction(function () use ($code, $operator, $validated): ScanPackageResult {
            $duplicatePackage = $this->findExistingPackageByPrimaryOrWarehouse($code);

            if ($duplicatePackage !== null) {
                $duplicatePackage->loadMissing('user');
                $ownerLabel = $duplicatePackage->user !== null
                    ? "{$duplicatePackage->user->name} ({$duplicatePackage->user->locker_code})"
                    : 'Sin cliente asignado';
                $receivedAt = $duplicatePackage->received_at?->format('d/m/Y H:i') ?? 'fecha no registrada';

                return new ScanPackageResult(
                    outcome: ScanOutcome::DuplicateBlocked,
                    scannedCode: $code,
                    title: 'Paquete duplicado bloqueado',
                    message: sprintf(
                        'El código %s ya fue recibido como %s (%s) el %s — %s.',
                        $code,
                        $duplicatePackage->warehouse_code,
                        $duplicatePackage->status?->label() ?? 'Registrado',
                        $receivedAt,
                        $ownerLabel,
                    ),
                    package: $duplicatePackage,
                );
            }

            $secondaryAlert = $this->detectSecondaryOrReshipmentTracking($code);

            if ($secondaryAlert !== null) {
                return $secondaryAlert;
            }

            $warehouseCode = $this->withSequenceLock(function (): string {
                $candidate = $this->computeNextWarehouseCode();

                if (Package::withTrashed()->where('warehouse_code', $candidate)->exists()) {
                    throw new RuntimeException("El código de bodega {$candidate} ya existe.");
                }

                return $candidate;
            });

            $prealert = $this->findActiveUnmatchedPrealert($code);

            $volumetricWeight = $this->calculateVolumetricWeight(
                $validated['length_in'],
                $validated['width_in'],
                $validated['height_in'],
            );

            $warehouse = $this->resolveWarehouse($validated['warehouse_id']);
            $locationLabel = $warehouse?->locationLabel() ?? 'Bodega Miami, FL';

            $now = now();

            if ($prealert !== null) {
                $prealert->loadMissing('user');

                $package = Package::query()->create([
                    'warehouse_code' => $warehouseCode,
                    'warehouse_id' => $warehouse?->getKey(),
                    'user_id' => $prealert->user_id,
                    'prealert_id' => $prealert->getKey(),
                    'received_by' => $operator->getKey(),
                    'tracking_number' => $code,
                    'carrier' => $validated['carrier'] ?? $prealert->carrier,
                    'locker_code_received' => $validated['locker_code_received'] ?? $prealert->user?->locker_code,
                    'description' => $prealert->item_description,
                    'declared_value_usd' => $prealert->declared_value_usd,
                    'weight_lb' => $validated['weight_lb'],
                    'length_in' => $validated['length_in'],
                    'width_in' => $validated['width_in'],
                    'height_in' => $validated['height_in'],
                    'volumetric_weight_lb' => $volumetricWeight,
                    'status' => LogisticsStatus::EnBodega,
                    'received_at' => $now,
                    'associated_at' => $now,
                    'warehouse_notes' => $validated['warehouse_notes'],
                ]);

                $prealert->forceFill([
                    'status' => LogisticsStatus::EnBodega,
                    'matched_at' => $now,
                ])->save();

                ShipmentEvent::query()->create([
                    'package_id' => $package->getKey(),
                    'prealert_id' => $prealert->getKey(),
                    'recorded_by' => $operator->getKey(),
                    'status' => LogisticsStatus::EnBodega,
                    'tracking_number' => $package->tracking_number,
                    'carrier' => $package->carrier,
                    'location' => $locationLabel,
                    'description' => sprintf(
                        'Paquete recibido en %s (%s) y asociado automáticamente a la prealerta de %s (%s).',
                        $locationLabel,
                        $package->warehouse_code,
                        $prealert->user?->name ?? 'Cliente',
                        $prealert->user?->locker_code ?? 'Sin casillero',
                    ),
                    'metadata' => [
                        'source' => 'scan_package',
                        'warehouse_id' => $warehouse?->getKey(),
                        'warehouse_code' => $package->warehouse_code,
                        'weight_lb' => $package->weight_lb !== null ? (float) $package->weight_lb : null,
                        'matched_prealert_id' => $prealert->getKey(),
                    ],
                    'is_public' => true,
                    'occurred_at' => $now,
                ]);

                $package->loadMissing(['user', 'prealert']);

                return new ScanPackageResult(
                    outcome: ScanOutcome::MatchedPrealert,
                    scannedCode: $code,
                    title: "Recibido en Bodega · {$package->warehouse_code}",
                    message: sprintf(
                        'Asociado a %s (%s). Prealerta #%d actualizada a En Bodega.',
                        $package->user?->name ?? 'Cliente',
                        $package->user?->locker_code ?? '—',
                        $prealert->getKey(),
                    ),
                    package: $package,
                    prealert: $prealert,
                );
            }

            $package = Package::query()->create([
                'warehouse_code' => $warehouseCode,
                'warehouse_id' => $warehouse?->getKey(),
                'user_id' => null,
                'prealert_id' => null,
                'received_by' => $operator->getKey(),
                'tracking_number' => $code,
                'carrier' => $validated['carrier'],
                'locker_code_received' => $validated['locker_code_received'],
                'declared_value_usd' => 0,
                'weight_lb' => $validated['weight_lb'],
                'length_in' => $validated['length_in'],
                'width_in' => $validated['width_in'],
                'height_in' => $validated['height_in'],
                'volumetric_weight_lb' => $volumetricWeight,
                'status' => LogisticsStatus::PorAsociar,
                'received_at' => $now,
                'warehouse_notes' => $validated['warehouse_notes'],
            ]);

            ShipmentEvent::query()->create([
                'package_id' => $package->getKey(),
                'recorded_by' => $operator->getKey(),
                'status' => LogisticsStatus::PorAsociar,
                'tracking_number' => $package->tracking_number,
                'carrier' => $package->carrier,
                'location' => $locationLabel,
                'description' => sprintf(
                    'Paquete %s escaneado en %s sin prealerta activa; queda pendiente por asociar a cliente.',
                    $package->warehouse_code,
                    $locationLabel,
                ),
                'metadata' => [
                    'source' => 'scan_package',
                    'warehouse_id' => $warehouse?->getKey(),
                    'warehouse_code' => $package->warehouse_code,
                    'locker_code_received' => $package->locker_code_received,
                ],
                'is_public' => false,
                'occurred_at' => $now,
            ]);

            return new ScanPackageResult(
                outcome: ScanOutcome::UnassociatedCreated,
                scannedCode: $code,
                title: "Sin Prealerta · {$package->warehouse_code} Por Asociar",
                message: sprintf(
                    'No existe prealerta activa para %s. Se registró en estado Por Asociar para revisión rápida.',
                    $code,
                ),
                package: $package,
            );
        }, attempts: 5);
    }

    /**
     * @throws AuthorizationException
     */
    private function ensureAuthorizedOperator(User $operator): void
    {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden recibir paquetes.');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{
     *     code: string,
     *     warehouse_id: ?int,
     *     carrier: ?string,
     *     weight_lb: ?float,
     *     length_in: ?float,
     *     width_in: ?float,
     *     height_in: ?float,
     *     locker_code_received: ?string,
     *     warehouse_notes: ?string
     * }
     *
     * @throws ValidationException
     */
    private function validateScanInput(string $rawCode, array $attributes): array
    {
        $normalizedCode = strtoupper(preg_replace('/\s+/', '', trim($rawCode)) ?? '');

        $normalized = [
            'code' => $normalizedCode,
            'warehouse_id' => isset($attributes['warehouse_id']) && $attributes['warehouse_id'] !== ''
                ? $attributes['warehouse_id']
                : null,
            'carrier' => isset($attributes['carrier']) && trim((string) $attributes['carrier']) !== ''
                ? trim((string) $attributes['carrier'])
                : null,
            'weight_lb' => isset($attributes['weight_lb']) && $attributes['weight_lb'] !== ''
                ? $attributes['weight_lb']
                : null,
            'length_in' => isset($attributes['length_in']) && $attributes['length_in'] !== ''
                ? $attributes['length_in']
                : null,
            'width_in' => isset($attributes['width_in']) && $attributes['width_in'] !== ''
                ? $attributes['width_in']
                : null,
            'height_in' => isset($attributes['height_in']) && $attributes['height_in'] !== ''
                ? $attributes['height_in']
                : null,
            'locker_code_received' => isset($attributes['locker_code_received']) && trim((string) $attributes['locker_code_received']) !== ''
                ? strtoupper(trim((string) $attributes['locker_code_received']))
                : null,
            'warehouse_notes' => isset($attributes['warehouse_notes']) && trim((string) $attributes['warehouse_notes']) !== ''
                ? trim((string) $attributes['warehouse_notes'])
                : null,
        ];

        $validator = Validator::make(
            $normalized,
            [
                'code' => ['required', 'string', 'min:4', 'max:100', 'regex:/^[A-Z0-9\-_]+$/'],
                'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
                'carrier' => ['nullable', 'string', Rule::in(Carrier::values())],
                'weight_lb' => ['nullable', 'numeric', 'min:0.01', 'max:9999.99'],
                'length_in' => ['nullable', 'numeric', 'min:0.1', 'max:999.99'],
                'width_in' => ['nullable', 'numeric', 'min:0.1', 'max:999.99'],
                'height_in' => ['nullable', 'numeric', 'min:0.1', 'max:999.99'],
                'locker_code_received' => ['nullable', 'string', 'max:30'],
                'warehouse_notes' => ['nullable', 'string', 'max:2000'],
            ],
            [
                'code.required' => 'Escanea o ingresa un código de barras/QR válido.',
                'code.min' => 'El código escaneado debe tener al menos 4 caracteres.',
                'code.regex' => 'El código escaneado contiene caracteres no permitidos.',
                'carrier.in' => 'La transportadora seleccionada no es válida.',
                'weight_lb.min' => 'El peso debe ser mayor a 0 lb.',
            ],
        );

        /** @var array<string, mixed> $clean */
        $clean = $validator->validate();

        return [
            'code' => (string) $clean['code'],
            'warehouse_id' => $clean['warehouse_id'] !== null ? (int) $clean['warehouse_id'] : null,
            'carrier' => $clean['carrier'] !== null ? (string) $clean['carrier'] : null,
            'weight_lb' => $clean['weight_lb'] !== null ? round((float) $clean['weight_lb'], 2) : null,
            'length_in' => $clean['length_in'] !== null ? round((float) $clean['length_in'], 2) : null,
            'width_in' => $clean['width_in'] !== null ? round((float) $clean['width_in'], 2) : null,
            'height_in' => $clean['height_in'] !== null ? round((float) $clean['height_in'], 2) : null,
            'locker_code_received' => $clean['locker_code_received'] !== null ? (string) $clean['locker_code_received'] : null,
            'warehouse_notes' => $clean['warehouse_notes'] !== null ? (string) $clean['warehouse_notes'] : null,
        ];
    }

    private function resolveWarehouse(?int $warehouseId): ?Warehouse
    {
        if ($warehouseId !== null) {
            return Warehouse::query()->active()->find($warehouseId) ?? Warehouse::resolveDefault();
        }

        return app(ActiveWarehouseService::class)->resolveForReception();
    }

    private function findExistingPackageByPrimaryOrWarehouse(string $code): ?Package
    {
        return Package::query()
            ->where(function (Builder $query) use ($code): void {
                $query->where('tracking_number', $code)
                    ->orWhere('warehouse_code', $code);
            })
            ->lockForUpdate()
            ->first();
    }

    private function detectSecondaryOrReshipmentTracking(string $code): ?ScanPackageResult
    {
        $packageWithSecondary = Package::query()
            ->where('secondary_tracking_number', $code)
            ->lockForUpdate()
            ->first();

        if ($packageWithSecondary !== null) {
            $packageWithSecondary->loadMissing('user');

            return new ScanPackageResult(
                outcome: ScanOutcome::SecondaryTrackingDetected,
                scannedCode: $code,
                title: 'Tracking secundario / reetiquetado detectado',
                message: sprintf(
                    'El código %s está registrado como tracking secundario del paquete %s (tracking principal: %s). No se duplicó el ingreso.',
                    $code,
                    $packageWithSecondary->warehouse_code,
                    $packageWithSecondary->tracking_number,
                ),
                package: $packageWithSecondary,
            );
        }

        $shipmentMatch = Shipment::query()
            ->where(function (Builder $query) use ($code): void {
                $query->where('tracking_number', $code)
                    ->orWhere('secondary_tracking_number', $code);
            })
            ->lockForUpdate()
            ->first();

        if ($shipmentMatch !== null) {
            $shipmentMatch->loadMissing(['user', 'package']);
            $kindLabel = $shipmentMatch->is_reshipment
                ? 'un reenvío'
                : 'una guía de despacho/nacional';

            return new ScanPackageResult(
                outcome: ScanOutcome::SecondaryTrackingDetected,
                scannedCode: $code,
                title: 'Guía de despacho o reenvío detectada',
                message: sprintf(
                    'El código %s corresponde a %s del envío %s (%s). Verifica si se trata de un reetiquetado antes de reingresarlo.',
                    $code,
                    $kindLabel,
                    $shipmentMatch->code,
                    $shipmentMatch->status?->label() ?? 'Registrado',
                ),
                package: $shipmentMatch->package,
                shipment: $shipmentMatch,
            );
        }

        return null;
    }

    private function findActiveUnmatchedPrealert(string $code): ?Prealert
    {
        return Prealert::query()
            ->where('tracking_number', $code)
            ->where('status', LogisticsStatus::Prealertado->value)
            ->whereDoesntHave('package')
            ->lockForUpdate()
            ->first();
    }

    private function calculateVolumetricWeight(?float $lengthIn, ?float $widthIn, ?float $heightIn): ?float
    {
        if ($lengthIn === null || $widthIn === null || $heightIn === null) {
            return null;
        }

        return round(($lengthIn * $widthIn * $heightIn) / 166, 2);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withSequenceLock(callable $callback): mixed
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            return $callback();
        }

        $acquired = $connection->selectOne(
            'SELECT GET_LOCK(?, ?) AS lock_acquired',
            [self::MYSQL_LOCK_NAME, self::LOCK_TIMEOUT_SECONDS],
        );

        if ((int) ($acquired->lock_acquired ?? 0) !== 1) {
            throw new RuntimeException('No fue posible adquirir el bloqueo secuencial para generar el código de bodega.');
        }

        try {
            return $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS lock_released', [self::MYSQL_LOCK_NAME]);
        }
    }

    private function computeNextWarehouseCode(): string
    {
        $prefixPattern = self::WAREHOUSE_PREFIX . '-%';

        $latestCode = Package::withTrashed()
            ->where('warehouse_code', 'like', $prefixPattern)
            ->orderByRaw('LENGTH(warehouse_code) DESC')
            ->orderByDesc('warehouse_code')
            ->lockForUpdate()
            ->value('warehouse_code');

        $nextNumber = 1;

        if (is_string($latestCode)) {
            $pattern = sprintf('/^%s-(\d+)$/', preg_quote(self::WAREHOUSE_PREFIX, '/'));

            if (preg_match($pattern, $latestCode, $matches) === 1) {
                $nextNumber = ((int) $matches[1]) + 1;
            }
        }

        return sprintf('%s-%0' . self::WAREHOUSE_PAD_LENGTH . 'd', self::WAREHOUSE_PREFIX, $nextNumber);
    }
}
