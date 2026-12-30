<?php

declare(strict_types=1);

namespace App\Actions\Consolidations;

use App\Enums\ConsolidationStatus;
use App\Enums\LiquidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Models\Consolidation;
use App\Models\Liquidation;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\LiquidationCalculatorService;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ConsolidatePackagesAction
{
    public const string CONSOLIDATION_PREFIX = 'CON';
    public const string LIQUIDATION_PREFIX = 'LIQ';
    public const int CODE_PAD_LENGTH = 5;

    private const string MYSQL_CONSOLIDATION_LOCK = 'iziprime_consolidation_code_sequence';
    private const string MYSQL_LIQUIDATION_LOCK = 'iziprime_liquidation_code_sequence';
    private const int LOCK_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly LiquidationCalculatorService $calculatorService,
    ) {}

    /**
     * Agrupa paquetes 'en_bodega' de un mismo cliente, crea la consolidación y congela su liquidación USD/COP.
     *
     * @param  list<int|string>  $packageIds
     * @param  array<string, mixed>  $financialData
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        int $clientId,
        array $packageIds,
        User $operator,
        array $financialData = [],
        bool $notify = true,
    ): Consolidation {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden consolidar y liquidar paquetes.');
        }

        $validated = $this->validateInput($clientId, $packageIds, $financialData);

        $consolidation = DB::transaction(function () use ($operator, $validated): Consolidation {
            $client = User::query()
                ->whereKey($validated['user_id'])
                ->lockForUpdate()
                ->first();

            if ($client === null || ! $client->isCliente() || ! $client->is_active) {
                throw ValidationException::withMessages([
                    'user_id' => 'El cliente seleccionado no existe, no tiene rol cliente o está inactivo.',
                ]);
            }

            /** @var Collection<int, Package> $packages */
            $packages = Package::query()
                ->whereIn('id', $validated['package_ids'])
                ->with(['prealert', 'warehouse'])
                ->lockForUpdate()
                ->get();

            $this->ensurePackagesAreEligible($packages, $validated['package_ids'], $client);

            $boxesCount = $packages->count();
            $realWeightSum = round((float) $packages->sum(static fn (Package $p): float => (float) ($p->weight_lb ?? 0)), 2);
            $volumetricWeightSum = round((float) $packages->sum(static fn (Package $p): float => (float) ($p->volumetric_weight_lb ?? 0)), 2);
            $computedBillableWeight = round((float) $packages->sum(static fn (Package $p): float => $p->billableWeightLb()), 2);
            $declaredValueSum = round((float) $packages->sum(static fn (Package $p): float => (float) ($p->declared_value_usd ?? 0)), 2);

            $effectiveBillableWeight = $validated['billable_weight_lb'] !== null && $validated['billable_weight_lb'] > 0
                ? $validated['billable_weight_lb']
                : $computedBillableWeight;

            if ($effectiveBillableWeight <= 0) {
                throw ValidationException::withMessages([
                    'billable_weight_lb' => 'El peso total en libras debe ser mayor a 0 lb. Pesa los paquetes o ingresa el peso consolidado.',
                ]);
            }

            $calculation = $this->calculatorService->calculate(
                boxesCount: $boxesCount,
                totalWeightLb: $effectiveBillableWeight,
                ratePerLbUsd: $validated['rate_per_lb_usd'],
                insuranceUsd: $validated['insurance_usd'],
                repackUsd: $validated['repack_usd'],
                reshippingUsd: $validated['reshipping_usd'],
                trmCop: $validated['exchange_rate_cop'],
            );

            $consolidationCode = $this->generateNextCode(
                Consolidation::class,
                self::CONSOLIDATION_PREFIX,
                self::MYSQL_CONSOLIDATION_LOCK,
            );
            $liquidationCode = $this->generateNextCode(
                Liquidation::class,
                self::LIQUIDATION_PREFIX,
                self::MYSQL_LIQUIDATION_LOCK,
            );

            $warehouseId = $this->resolveConsolidationWarehouseId($packages);
            $paymentStatus = PaymentStatus::from($validated['payment_status']);
            $now = now();

            $consolidation = Consolidation::query()->create([
                'code' => $consolidationCode,
                'user_id' => $client->getKey(),
                'warehouse_id' => $warehouseId,
                'created_by' => $operator->getKey(),
                'status' => ConsolidationStatus::Liquidada,
                'total_packages' => $calculation->boxesCount,
                'total_weight_lb' => $realWeightSum > 0 ? $realWeightSum : $calculation->totalWeightLb,
                'volumetric_weight_lb' => $volumetricWeightSum,
                'billable_weight_lb' => $calculation->totalWeightLb,
                'declared_value_usd' => $declaredValueSum,
                'repack_requested' => $calculation->repackUsd > 0 || $validated['repack_requested'],
                'insurance_requested' => $calculation->insuranceUsd > 0 || $validated['insurance_requested'],
                'content_description' => $validated['content_description'],
                'warehouse_notes' => $validated['warehouse_notes'],
                'consolidated_at' => $now,
            ]);

            $liquidationStatus = $paymentStatus === PaymentStatus::Pendiente
                ? LiquidationStatus::Pendiente
                : LiquidationStatus::Pagada;

            $liquidation = Liquidation::query()->create([
                'code' => $liquidationCode,
                'user_id' => $client->getKey(),
                'consolidation_id' => $consolidation->getKey(),
                'liquidated_by' => $operator->getKey(),
                'status' => $liquidationStatus,
                'payment_status' => $paymentStatus,
                'boxes_count' => $calculation->boxesCount,
                'billable_weight_lb' => $calculation->totalWeightLb,
                'rate_per_lb_usd' => $calculation->ratePerLbUsd,
                'freight_usd' => $calculation->freightUsd,
                'insurance_usd' => $calculation->insuranceUsd,
                'repack_usd' => $calculation->repackUsd,
                'reshipping_usd' => $calculation->reshippingUsd,
                'customs_tax_usd' => 0,
                'handling_fee_usd' => 0,
                'discount_usd' => 0,
                'total_usd' => $calculation->totalUsd,
                'exchange_rate_cop' => $calculation->trmCop,
                'total_cop' => $calculation->totalCop,
                'payment_method' => $paymentStatus === PaymentStatus::Pendiente ? null : $validated['payment_method'],
                'payment_reference' => $paymentStatus === PaymentStatus::Pendiente ? null : $validated['payment_reference'],
                'content_description' => $validated['content_description'],
                'paid_at' => $paymentStatus === PaymentStatus::Pendiente ? null : $now,
                'frozen_at' => $now,
                'notes' => $validated['warehouse_notes'],
                'calculation_snapshot' => [
                    ...$calculation->toSnapshot($validated['package_ids']),
                    'consolidation_code' => $consolidation->code,
                    'liquidation_code' => $liquidationCode,
                    'created_by' => $operator->getKey(),
                ],
            ]);

            $locationLabel = $packages->first()?->warehouse?->locationLabel() ?? 'Bodega Miami, FL';

            foreach ($packages as $package) {
                $package->forceFill([
                    'consolidation_id' => $consolidation->getKey(),
                    'status' => LogisticsStatus::Consolidado,
                ])->save();

                if ($package->prealert_id !== null) {
                    Prealert::query()
                        ->whereKey($package->prealert_id)
                        ->update(['status' => LogisticsStatus::Consolidado->value]);
                }

                ShipmentEvent::query()->create([
                    'package_id' => $package->getKey(),
                    'prealert_id' => $package->prealert_id,
                    'consolidation_id' => $consolidation->getKey(),
                    'recorded_by' => $operator->getKey(),
                    'status' => LogisticsStatus::Consolidado,
                    'tracking_number' => $package->tracking_number,
                    'carrier' => $package->carrier,
                    'location' => $locationLabel,
                    'description' => sprintf(
                        'Paquete %s consolidado en %s (%d caja(s), %s lb) · Liquidación %s.',
                        $package->warehouse_code,
                        $consolidation->code,
                        $calculation->boxesCount,
                        number_format($calculation->totalWeightLb, 2, '.', ','),
                        $liquidation->code,
                    ),
                    'metadata' => [
                        'source' => 'consolidate_packages',
                        'consolidation_id' => $consolidation->getKey(),
                        'consolidation_code' => $consolidation->code,
                        'liquidation_id' => $liquidation->getKey(),
                        'liquidation_code' => $liquidation->code,
                        'total_usd' => $calculation->totalUsd,
                        'total_cop' => $calculation->totalCop,
                    ],
                    'is_public' => true,
                    'occurred_at' => $now,
                ]);
            }

            return $consolidation->load(['user', 'packages', 'latestLiquidation', 'warehouse']);
        }, attempts: 5);

        if ($notify) {
            $liquidation = $consolidation->latestLiquidation;

            Notification::make()
                ->title("Consolidación {$consolidation->code} generada")
                ->body(sprintf(
                    '%d caja(s) · %s lb · Total: USD $%s / COP $%s (%s).',
                    $consolidation->total_packages,
                    number_format((float) $consolidation->billable_weight_lb, 2, '.', ','),
                    number_format((float) ($liquidation?->total_usd ?? 0), 2, '.', ','),
                    number_format((float) ($liquidation?->total_cop ?? 0), 0, ',', '.'),
                    $liquidation?->payment_status?->label() ?? 'Pendiente',
                ))
                ->icon('heroicon-o-squares-plus')
                ->success()
                ->send();
        }

        return $consolidation;
    }

    /**
     * @param  list<int|string>  $packageIds
     * @param  array<string, mixed>  $financialData
     * @return array{
     *     user_id: int,
     *     package_ids: list<int>,
     *     billable_weight_lb: ?float,
     *     rate_per_lb_usd: float,
     *     insurance_usd: float,
     *     repack_usd: float,
     *     reshipping_usd: float,
     *     exchange_rate_cop: float,
     *     repack_requested: bool,
     *     insurance_requested: bool,
     *     payment_status: string,
     *     payment_method: ?string,
     *     payment_reference: ?string,
     *     content_description: ?string,
     *     warehouse_notes: ?string
     * }
     *
     * @throws ValidationException
     */
    private function validateInput(int $clientId, array $packageIds, array $financialData): array
    {
        $cleanPackageIds = array_values(array_unique(array_map('intval', array_filter($packageIds, static fn ($id): bool => is_numeric($id) && (int) $id > 0))));

        $normalized = [
            'user_id' => $clientId,
            'package_ids' => $cleanPackageIds,
            'billable_weight_lb' => isset($financialData['billable_weight_lb']) && $financialData['billable_weight_lb'] !== ''
                ? $financialData['billable_weight_lb']
                : null,
            'rate_per_lb_usd' => $financialData['rate_per_lb_usd'] ?? config('iziprime.liquidation.default_rate_per_lb_usd', 3.00),
            'insurance_usd' => $financialData['insurance_usd'] ?? 0,
            'repack_usd' => $financialData['repack_usd'] ?? 0,
            'reshipping_usd' => $financialData['reshipping_usd'] ?? 0,
            'exchange_rate_cop' => $financialData['exchange_rate_cop'] ?? config('iziprime.liquidation.default_trm_cop', 4200.00),
            'repack_requested' => (bool) ($financialData['repack_requested'] ?? false),
            'insurance_requested' => (bool) ($financialData['insurance_requested'] ?? false),
            'payment_status' => $financialData['payment_status'] instanceof PaymentStatus
                ? $financialData['payment_status']->value
                : (string) ($financialData['payment_status'] ?? PaymentStatus::Pendiente->value),
            'payment_method' => isset($financialData['payment_method']) && trim((string) $financialData['payment_method']) !== ''
                ? trim((string) $financialData['payment_method'])
                : null,
            'payment_reference' => isset($financialData['payment_reference']) && trim((string) $financialData['payment_reference']) !== ''
                ? trim((string) $financialData['payment_reference'])
                : null,
            'content_description' => isset($financialData['content_description']) && trim((string) $financialData['content_description']) !== ''
                ? trim((string) $financialData['content_description'])
                : null,
            'warehouse_notes' => isset($financialData['warehouse_notes']) && trim((string) $financialData['warehouse_notes']) !== ''
                ? trim((string) $financialData['warehouse_notes'])
                : null,
        ];

        $validator = Validator::make(
            $normalized,
            [
                'user_id' => ['required', 'integer', 'min:1'],
                'package_ids' => ['required', 'array', 'min:1'],
                'package_ids.*' => ['required', 'integer', 'min:1'],
                'billable_weight_lb' => ['nullable', 'numeric', 'min:0.01', 'max:99999.99'],
                'rate_per_lb_usd' => ['required', 'numeric', 'min:0', 'max:9999.99'],
                'insurance_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'repack_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'reshipping_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'exchange_rate_cop' => ['required', 'numeric', 'min:1', 'max:99999.99'],
                'repack_requested' => ['required', 'boolean'],
                'insurance_requested' => ['required', 'boolean'],
                'payment_status' => ['required', 'string', Rule::in(PaymentStatus::values())],
                'payment_method' => ['nullable', 'string', 'max:60'],
                'payment_reference' => ['nullable', 'string', 'max:120'],
                'content_description' => ['nullable', 'string', 'max:2000'],
                'warehouse_notes' => ['nullable', 'string', 'max:2000'],
            ],
            [
                'user_id.required' => 'Debes seleccionar un cliente.',
                'package_ids.required' => 'Debes seleccionar al menos un paquete en bodega.',
                'package_ids.min' => 'Debes seleccionar al menos un paquete en bodega.',
                'exchange_rate_cop.min' => 'La TRM (COP) debe ser mayor a 0.',
                'payment_status.in' => 'El estado de pago seleccionado no es válido.',
            ],
        );

        /** @var array<string, mixed> $clean */
        $clean = $validator->validate();

        return [
            'user_id' => (int) $clean['user_id'],
            'package_ids' => array_map('intval', $clean['package_ids']),
            'billable_weight_lb' => $clean['billable_weight_lb'] !== null ? round((float) $clean['billable_weight_lb'], 2) : null,
            'rate_per_lb_usd' => round((float) $clean['rate_per_lb_usd'], 2),
            'insurance_usd' => round((float) $clean['insurance_usd'], 2),
            'repack_usd' => round((float) $clean['repack_usd'], 2),
            'reshipping_usd' => round((float) $clean['reshipping_usd'], 2),
            'exchange_rate_cop' => round((float) $clean['exchange_rate_cop'], 2),
            'repack_requested' => (bool) $clean['repack_requested'],
            'insurance_requested' => (bool) $clean['insurance_requested'],
            'payment_status' => (string) $clean['payment_status'],
            'payment_method' => $clean['payment_method'] !== null ? (string) $clean['payment_method'] : null,
            'payment_reference' => $clean['payment_reference'] !== null ? (string) $clean['payment_reference'] : null,
            'content_description' => $clean['content_description'] !== null ? (string) $clean['content_description'] : null,
            'warehouse_notes' => $clean['warehouse_notes'] !== null ? (string) $clean['warehouse_notes'] : null,
        ];
    }

    /**
     * @param  Collection<int, Package>  $packages
     * @param  list<int>  $requestedIds
     *
     * @throws ValidationException
     */
    private function ensurePackagesAreEligible(Collection $packages, array $requestedIds, User $client): void
    {
        if ($packages->count() !== count($requestedIds)) {
            throw ValidationException::withMessages([
                'package_ids' => 'Uno o más paquetes seleccionados no existen o fueron eliminados.',
            ]);
        }

        foreach ($packages as $package) {
            if ($package->user_id === null || (int) $package->user_id !== (int) $client->getKey()) {
                throw ValidationException::withMessages([
                    'package_ids' => "El paquete {$package->warehouse_code} no pertenece al cliente {$client->name} ({$client->locker_code}).",
                ]);
            }

            if ($package->consolidation_id !== null || $package->status !== LogisticsStatus::EnBodega) {
                $statusLabel = $package->status?->label() ?? 'No disponible';

                throw ValidationException::withMessages([
                    'package_ids' => "El paquete {$package->warehouse_code} ya no está disponible para consolidar (estado actual: {$statusLabel}).",
                ]);
            }

            $hasActiveLiquidation = Liquidation::query()
                ->where('package_id', $package->getKey())
                ->where('status', '!=', LiquidationStatus::Anulada->value)
                ->exists();

            if ($hasActiveLiquidation) {
                throw ValidationException::withMessages([
                    'package_ids' => "El paquete {$package->warehouse_code} ya cuenta con una liquidación activa.",
                ]);
            }

            if ($package->shipments()->exists()) {
                throw ValidationException::withMessages([
                    'package_ids' => "El paquete {$package->warehouse_code} ya tiene un despacho registrado.",
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Package>  $packages
     */
    private function resolveConsolidationWarehouseId(Collection $packages): ?int
    {
        $warehouseIds = $packages
            ->pluck('warehouse_id')
            ->filter()
            ->unique()
            ->values();

        if ($warehouseIds->count() === 1) {
            return (int) $warehouseIds->first();
        }

        return app(ActiveWarehouseService::class)->resolveForReception()?->getKey();
    }

    /**
     * @param  class-string<Consolidation|Liquidation>  $modelClass
     */
    private function generateNextCode(string $modelClass, string $prefix, string $lockName): string
    {
        $connection = DB::connection();

        $compute = static function () use ($modelClass, $prefix): string {
            $latestCode = $modelClass::withTrashed()
                ->where('code', 'like', "{$prefix}-%")
                ->orderByRaw('LENGTH(code) DESC')
                ->orderByDesc('code')
                ->lockForUpdate()
                ->value('code');

            $nextNumber = 1;

            if (is_string($latestCode)) {
                $pattern = sprintf('/^%s-(\d+)$/', preg_quote($prefix, '/'));

                if (preg_match($pattern, $latestCode, $matches) === 1) {
                    $nextNumber = ((int) $matches[1]) + 1;
                }
            }

            return sprintf('%s-%0' . self::CODE_PAD_LENGTH . 'd', $prefix, $nextNumber);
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
