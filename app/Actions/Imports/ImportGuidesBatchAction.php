<?php

declare(strict_types=1);

namespace App\Actions\Imports;

use App\Enums\ConsolidationStatus;
use App\Enums\LiquidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Consolidation;
use App\Models\GuideImportBatch;
use App\Models\Liquidation;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ActiveWarehouseService;
use App\Services\LiquidationCalculatorService;
use App\Services\PackageReceptionService;
use App\Services\ShipmentTrackingService;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ImportGuidesBatchAction
{
    public const string BATCH_PREFIX = 'IMP';
    public const int CODE_PAD_LENGTH = 5;

    private const string MYSQL_BATCH_LOCK = 'iziprime_import_batch_code_sequence';
    private const string MYSQL_WAREHOUSE_LOCK = 'iziprime_warehouse_code_sequence';
    private const string MYSQL_CONSOLIDATION_LOCK = 'iziprime_consolidation_code_sequence';
    private const string MYSQL_LIQUIDATION_LOCK = 'iziprime_liquidation_code_sequence';
    private const int LOCK_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly LiquidationCalculatorService $calculatorService,
        private readonly ShipmentTrackingService $trackingService,
    ) {}

    /**
     * Confirma e importa un lote de guías externas dentro de DB::transaction,
     * creando paquetes, consolidaciones, liquidaciones congeladas y trazabilidad.
     *
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        array $rows,
        User $operator,
        string $originalFilename,
        string $detectedFormat,
        float $defaultRatePerLbUsd,
        float $trmCop,
        ?int $warehouseId = null,
        bool $notify = true,
    ): GuideImportBatch {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden importar lotes de guías.');
        }

        if ($trmCop < 1) {
            throw ValidationException::withMessages([
                'trmCop' => 'La TRM del lote debe ser mayor a 0 COP.',
            ]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'rows' => 'No hay filas cargadas en el lote para importar.',
            ]);
        }

        [$includedRows, $initialNovelties, $duplicateCount, $skippedCount] = $this->partitionAndValidateRows($rows);

        if ($includedRows === []) {
            throw ValidationException::withMessages([
                'rows' => 'Debes incluir al menos una guía válida y sin duplicar para confirmar el lote.',
            ]);
        }

        $batch = DB::transaction(function () use (
            $rows,
            $includedRows,
            $initialNovelties,
            $duplicateCount,
            $skippedCount,
            $operator,
            $originalFilename,
            $detectedFormat,
            $defaultRatePerLbUsd,
            $trmCop,
            $warehouseId,
        ): GuideImportBatch {
            $warehouse = $this->resolveWarehouse($warehouseId);
            $locationLabel = $warehouse?->locationLabel() ?? 'Bodega Miami, FL';

            $clientIds = array_values(array_unique(array_column($includedRows, 'client_id')));
            $clientsById = User::query()
                ->whereIn('id', $clientIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($clientIds as $cid) {
                $client = $clientsById->get($cid);
                if (! $client instanceof User || ! $client->isCliente() || ! $client->is_active) {
                    throw ValidationException::withMessages([
                        'rows' => "El cliente con ID #{$cid} no existe o se encuentra inactivo.",
                    ]);
                }
            }

            $batchCode = $this->generateNextCode(
                GuideImportBatch::class,
                'code',
                self::BATCH_PREFIX,
                self::MYSQL_BATCH_LOCK,
                false,
            );

            $novelties = $initialNovelties;
            $importedItems = [];
            $totalWeightLb = 0.0;
            $totalUsd = 0.0;
            $totalCop = 0;
            $concurrentDuplicates = 0;
            $now = now();

            /** @var array<int, list<array<string, mixed>>> $validItemsByClient */
            $validItemsByClient = [];

            foreach ($includedRows as $item) {
                $tracking = $item['tracking_number'];

                $alreadyExists = Package::query()
                    ->where(static function ($query) use ($tracking): void {
                        $query->where('tracking_number', $tracking)
                            ->orWhere('secondary_tracking_number', $tracking)
                            ->orWhere('warehouse_code', $tracking);
                    })
                    ->lockForUpdate()
                    ->first();

                $alreadyShipment = Shipment::withTrashed()
                    ->where(static function ($query) use ($tracking): void {
                        $query->where('tracking_number', $tracking)
                            ->orWhere('code', $tracking);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($alreadyExists !== null || $alreadyShipment !== null) {
                    $concurrentDuplicates++;
                    $existingCode = $alreadyExists?->warehouse_code ?? $alreadyShipment?->code ?? $tracking;
                    $novelties[] = [
                        'line_number' => $item['line_number'],
                        'tracking_number' => $tracking,
                        'type' => 'duplicate_db',
                        'detail' => "Omitida en confirmación: ya existía como {$existingCode}.",
                    ];

                    continue;
                }

                $validItemsByClient[$item['client_id']][] = $item;
            }

            foreach ($validItemsByClient as $clientId => $clientItems) {
                /** @var User $client */
                $client = $clientsById->get($clientId);

                $consolidationCode = $this->generateNextCode(
                    Consolidation::class,
                    'code',
                    'CON',
                    self::MYSQL_CONSOLIDATION_LOCK,
                    true,
                );
                $liquidationCode = $this->generateNextCode(
                    Liquidation::class,
                    'code',
                    'LIQ',
                    self::MYSQL_LIQUIDATION_LOCK,
                    true,
                );

                $clientBoxes = 0;
                $clientWeightLb = 0.0;
                $clientFreightUsd = 0.0;
                $clientInsuranceUsd = 0.0;
                $clientRepackUsd = 0.0;
                $clientReshippingUsd = 0.0;
                $clientDeclaredValueUsd = 0.0;
                $preparedGuides = [];
                $contentParts = [];

                foreach ($clientItems as $item) {
                    $tracking = $item['tracking_number'];

                    $matchedPrealert = Prealert::query()
                        ->where('tracking_number', $tracking)
                        ->where('user_id', $client->getKey())
                        ->where('status', LogisticsStatus::Prealertado->value)
                        ->whereDoesntHave('package')
                        ->lockForUpdate()
                        ->first();

                    $guideCalc = $this->calculatorService->calculate(
                        boxesCount: $item['boxes_count'],
                        totalWeightLb: $item['weight_lb'],
                        ratePerLbUsd: $item['rate_per_lb_usd'],
                        insuranceUsd: $item['insurance_usd'],
                        repackUsd: $item['repack_usd'],
                        reshippingUsd: $item['reshipping_usd'],
                        trmCop: $trmCop,
                    );

                    $declaredValueUsd = $matchedPrealert !== null
                        ? round((float) $matchedPrealert->declared_value_usd, 2)
                        : 0.0;

                    $guideContentText = $item['content_description']
                        ?? ($item['sender_name'] !== null ? "Remitente: {$item['sender_name']}" : null);

                    if ($guideContentText !== null) {
                        $contentParts[] = "{$tracking} ({$guideContentText})";
                    }

                    $clientBoxes += $guideCalc->boxesCount;
                    $clientWeightLb = round($clientWeightLb + $guideCalc->totalWeightLb, 2);
                    $clientFreightUsd = round($clientFreightUsd + $guideCalc->freightUsd, 2);
                    $clientInsuranceUsd = round($clientInsuranceUsd + $guideCalc->insuranceUsd, 2);
                    $clientRepackUsd = round($clientRepackUsd + $guideCalc->repackUsd, 2);
                    $clientReshippingUsd = round($clientReshippingUsd + $guideCalc->reshippingUsd, 2);
                    $clientDeclaredValueUsd = round($clientDeclaredValueUsd + $declaredValueUsd, 2);

                    $preparedGuides[] = [
                        'item' => $item,
                        'prealert' => $matchedPrealert,
                        'calc' => $guideCalc,
                        'declared_value_usd' => $declaredValueUsd,
                        'content_text' => $guideContentText,
                    ];
                }

                $guidesCount = count($preparedGuides);
                $clientEffectiveRateUsd = $clientWeightLb > 0
                    ? round($clientFreightUsd / $clientWeightLb, 2)
                    : round($defaultRatePerLbUsd, 2);
                $clientTotalUsd = round(
                    $clientFreightUsd + $clientInsuranceUsd + $clientRepackUsd + $clientReshippingUsd,
                    2,
                );
                $clientTotalCop = (int) round($clientTotalUsd * $trmCop, 0);
                $consolidationContent = $contentParts !== []
                    ? implode(' | ', array_slice($contentParts, 0, 10))
                    : "Lote {$batchCode} ({$guidesCount} guía(s))";

                $consolidation = Consolidation::query()->create([
                    'code' => $consolidationCode,
                    'user_id' => $client->getKey(),
                    'warehouse_id' => $warehouse?->getKey(),
                    'created_by' => $operator->getKey(),
                    'status' => ConsolidationStatus::Despachada,
                    'total_packages' => $clientBoxes,
                    'total_weight_lb' => $clientWeightLb,
                    'volumetric_weight_lb' => 0,
                    'billable_weight_lb' => $clientWeightLb,
                    'declared_value_usd' => $clientDeclaredValueUsd,
                    'repack_requested' => $clientRepackUsd > 0,
                    'insurance_requested' => $clientInsuranceUsd > 0,
                    'content_description' => $consolidationContent,
                    'warehouse_notes' => "Importada y despachada en lote {$batchCode} ({$guidesCount} guía(s) · {$originalFilename}).",
                    'consolidated_at' => $now,
                    'dispatched_at' => $now,
                ]);

                $createdPackages = [];
                $guideSnapshots = [];

                foreach ($preparedGuides as $prepared) {
                    $item = $prepared['item'];
                    $matchedPrealert = $prepared['prealert'];
                    $guideCalc = $prepared['calc'];
                    $tracking = $item['tracking_number'];

                    $warehouseCode = $this->generateNextCode(
                        Package::class,
                        'warehouse_code',
                        PackageReceptionService::WAREHOUSE_PREFIX,
                        self::MYSQL_WAREHOUSE_LOCK,
                        true,
                    );

                    $receivedAt = $this->parseReceivedTimestamp($item['received_at'], $now);

                    $package = Package::query()->create([
                        'warehouse_code' => $warehouseCode,
                        'warehouse_id' => $warehouse?->getKey(),
                        'user_id' => $client->getKey(),
                        'prealert_id' => $matchedPrealert?->getKey(),
                        'consolidation_id' => $consolidation->getKey(),
                        'received_by' => $operator->getKey(),
                        'tracking_number' => $tracking,
                        'carrier' => $item['carrier'],
                        'locker_code_received' => $client->locker_code,
                        'description' => $prepared['content_text'],
                        'declared_value_usd' => $prepared['declared_value_usd'],
                        'weight_lb' => $guideCalc->totalWeightLb,
                        'status' => LogisticsStatus::Despachado,
                        'received_at' => $receivedAt,
                        'associated_at' => $now,
                        'dispatched_at' => $now,
                        'warehouse_notes' => "Ingreso masivo {$batchCode}" . ($item['sender_name'] !== null ? " · {$item['sender_name']}" : ''),
                    ]);

                    if ($matchedPrealert !== null) {
                        $matchedPrealert->forceFill([
                            'status' => LogisticsStatus::Despachado,
                            'matched_at' => $now,
                        ])->save();
                    }

                    $createdPackages[] = [
                        'package' => $package,
                        'prealert' => $matchedPrealert,
                        'calc' => $guideCalc,
                        'item' => $item,
                    ];

                    $guideSnapshots[] = [
                        'package_id' => $package->getKey(),
                        'warehouse_code' => $package->warehouse_code,
                        'tracking_number' => $tracking,
                        'boxes_count' => $guideCalc->boxesCount,
                        'weight_lb' => $guideCalc->totalWeightLb,
                        'rate_per_lb_usd' => $guideCalc->ratePerLbUsd,
                        'freight_usd' => $guideCalc->freightUsd,
                        'insurance_usd' => $guideCalc->insuranceUsd,
                        'repack_usd' => $guideCalc->repackUsd,
                        'reshipping_usd' => $guideCalc->reshippingUsd,
                        'total_usd' => $guideCalc->totalUsd,
                        'external_recipient' => $item['external_recipient'],
                        'destination_city_co' => $item['destination_city_co'],
                    ];
                }

                $packageIds = array_map(
                    static fn (array $entry): int => (int) $entry['package']->getKey(),
                    $createdPackages,
                );

                $liquidation = Liquidation::query()->create([
                    'code' => $liquidationCode,
                    'user_id' => $client->getKey(),
                    'consolidation_id' => $consolidation->getKey(),
                    'package_id' => count($packageIds) === 1 ? $packageIds[0] : null,
                    'liquidated_by' => $operator->getKey(),
                    'status' => LiquidationStatus::Pendiente,
                    'payment_status' => PaymentStatus::Pendiente,
                    'boxes_count' => $clientBoxes,
                    'billable_weight_lb' => $clientWeightLb,
                    'rate_per_lb_usd' => $clientEffectiveRateUsd,
                    'freight_usd' => $clientFreightUsd,
                    'insurance_usd' => $clientInsuranceUsd,
                    'repack_usd' => $clientRepackUsd,
                    'reshipping_usd' => $clientReshippingUsd,
                    'customs_tax_usd' => 0,
                    'handling_fee_usd' => 0,
                    'discount_usd' => 0,
                    'total_usd' => $clientTotalUsd,
                    'exchange_rate_cop' => round($trmCop, 2),
                    'total_cop' => $clientTotalCop,
                    'content_description' => $consolidationContent,
                    'frozen_at' => $now,
                    'notes' => "Generada desde lote de importación {$batchCode} ({$guidesCount} guía(s) agrupadas del cliente).",
                    'calculation_snapshot' => [
                        'boxes_count' => $clientBoxes,
                        'total_weight_lb' => $clientWeightLb,
                        'rate_per_lb_usd' => $clientEffectiveRateUsd,
                        'freight_usd' => $clientFreightUsd,
                        'insurance_usd' => $clientInsuranceUsd,
                        'repack_usd' => $clientRepackUsd,
                        'reshipping_usd' => $clientReshippingUsd,
                        'total_usd' => $clientTotalUsd,
                        'trm_cop' => round($trmCop, 2),
                        'total_cop' => $clientTotalCop,
                        'package_ids' => $packageIds,
                        'guides_count' => $guidesCount,
                        'guides' => $guideSnapshots,
                        'import_batch_code' => $batchCode,
                        'original_filename' => $originalFilename,
                        'frozen_at' => $now->toIso8601String(),
                    ],
                ]);

                foreach ($createdPackages as $entry) {
                    /** @var Package $pkg */
                    $pkg = $entry['package'];
                    $matchedPrealert = $entry['prealert'];
                    $guideCalc = $entry['calc'];
                    $item = $entry['item'];

                    $shipmentCode = $this->trackingService->generateNextShipmentCode();
                    $destinationCity = filled($client->city_co)
                        ? trim((string) $client->city_co)
                        : ($item['destination_city_co'] ?? null);
                    $destinationAddress = filled($client->address_co)
                        ? trim((string) $client->address_co)
                        : null;

                    $shipment = Shipment::query()->create([
                        'code' => $shipmentCode,
                        'user_id' => $client->getKey(),
                        'consolidation_id' => $consolidation->getKey(),
                        'package_id' => $pkg->getKey(),
                        'liquidation_id' => $liquidation->getKey(),
                        'created_by' => $operator->getKey(),
                        'carrier' => $item['carrier'] ?? 'IZIPrime Air Cargo',
                        'tracking_number' => $pkg->tracking_number,
                        'recipient_name' => $client->name,
                        'recipient_phone' => $client->phone,
                        'destination_city_co' => $destinationCity,
                        'destination_address_co' => $destinationAddress,
                        'status' => ShipmentStatus::Despachado,
                        'dispatched_at' => $now,
                        'notes' => "Guía consolidada importada desde ControlBox en lote {$batchCode}.",
                    ]);

                    ShipmentEvent::query()->create([
                        'shipment_id' => $shipment->getKey(),
                        'package_id' => $pkg->getKey(),
                        'prealert_id' => $matchedPrealert?->getKey(),
                        'consolidation_id' => $consolidation->getKey(),
                        'recorded_by' => $operator->getKey(),
                        'status' => LogisticsStatus::Despachado,
                        'tracking_number' => $pkg->tracking_number,
                        'carrier' => $shipment->carrier,
                        'location' => $locationLabel,
                        'description' => sprintf(
                            'Guía consolidada %s importada como Despachada en lote %s (%d caja(s), %s lb) y facturada en %s.',
                            $pkg->tracking_number,
                            $batchCode,
                            $guideCalc->boxesCount,
                            number_format($guideCalc->totalWeightLb, 2, '.', ','),
                            $liquidation->code,
                        ),
                        'metadata' => [
                            'source' => 'external_guide_import',
                            'batch_code' => $batchCode,
                            'shipment_code' => $shipment->code,
                            'shipment_status' => ShipmentStatus::Despachado->value,
                            'shipment_status_label' => ShipmentStatus::Despachado->label(),
                            'consolidation_code' => $consolidation->code,
                            'liquidation_code' => $liquidation->code,
                        ],
                        'is_public' => true,
                        'occurred_at' => $now,
                    ]);

                    $importedItems[] = [
                        'tracking_number' => $pkg->tracking_number,
                        'warehouse_code' => $pkg->warehouse_code,
                        'shipment_code' => $shipment->code,
                        'consolidation_code' => $consolidation->code,
                        'liquidation_code' => $liquidationCode,
                        'locker_code' => $client->locker_code,
                        'client_name' => $client->name,
                        'boxes_count' => $guideCalc->boxesCount,
                        'weight_lb' => $guideCalc->totalWeightLb,
                        'total_usd' => $guideCalc->totalUsd,
                        'total_cop' => $guideCalc->totalCop,
                    ];
                }

                $totalWeightLb = round($totalWeightLb + $clientWeightLb, 2);
                $totalUsd = round($totalUsd + $clientTotalUsd, 2);
                $totalCop += $clientTotalCop;
            }

            if ($importedItems === []) {
                throw ValidationException::withMessages([
                    'rows' => 'Ninguna guía pudo importarse porque todas ya existían como duplicadas en bodega.',
                ]);
            }

            return GuideImportBatch::query()->create([
                'code' => $batchCode,
                'warehouse_id' => $warehouse?->getKey(),
                'imported_by' => $operator->getKey(),
                'original_filename' => $originalFilename,
                'detected_format' => $detectedFormat,
                'default_rate_per_lb_usd' => round($defaultRatePerLbUsd, 2),
                'trm_cop' => round($trmCop, 2),
                'total_rows' => count($rows),
                'imported_count' => count($importedItems),
                'duplicate_count' => $duplicateCount + $concurrentDuplicates,
                'skipped_count' => $skippedCount,
                'total_weight_lb' => $totalWeightLb,
                'total_usd' => $totalUsd,
                'total_cop' => $totalCop,
                'imported_items' => $importedItems,
                'novelties' => $novelties,
            ]);
        }, attempts: 5);

        if ($notify) {
            $noveltiesTotal = $batch->duplicate_count + $batch->skipped_count;
            $uniqueLiquidations = count(array_unique(array_column($batch->imported_items ?? [], 'liquidation_code')));
            $noveltySummary = $noveltiesTotal > 0
                ? " · Novedades/omitidas: {$noveltiesTotal} ({$batch->duplicate_count} duplicada(s))"
                : ' · Sin novedades pendientes';

            Notification::make()
                ->title("Lote {$batch->code} importado ({$batch->imported_count} guía(s) · {$uniqueLiquidations} factura(s))")
                ->body(sprintf(
                    'Peso: %s lb · Total: USD $%s / COP $%s%s.',
                    number_format((float) $batch->total_weight_lb, 2, '.', ','),
                    number_format((float) $batch->total_usd, 2, '.', ','),
                    number_format((float) $batch->total_cop, 0, ',', '.'),
                    $noveltySummary,
                ))
                ->icon('heroicon-o-check-badge')
                ->color($noveltiesTotal > 0 ? 'warning' : 'success')
                ->duration(8000)
                ->send();
        }

        return $batch;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     0: list<array{
     *         line_number: int,
     *         tracking_number: string,
     *         received_at: string,
     *         boxes_count: int,
     *         weight_lb: float,
     *         sender_name: ?string,
     *         carrier: ?string,
     *         external_recipient: ?string,
     *         content_description: ?string,
     *         client_id: int,
     *         rate_per_lb_usd: float,
     *         insurance_usd: float,
     *         repack_usd: float,
     *         reshipping_usd: float
     *     }>,
     *     1: list<array<string, mixed>>,
     *     2: int,
     *     3: int
     * }
     *
     * @throws ValidationException
     */
    private function partitionAndValidateRows(array $rows): array
    {
        $included = [];
        $novelties = [];
        $duplicateCount = 0;
        $skippedCount = 0;
        $seenIncludedTrackings = [];

        foreach ($rows as $idx => $raw) {
            $lineNumber = (int) ($raw['line_number'] ?? ($idx + 1));
            $tracking = strtoupper(preg_replace('/\s+/', '', trim((string) ($raw['tracking_number'] ?? ''))) ?? '');
            $isDuplicate = ! empty($raw['duplicate_in_db']) || ! empty($raw['duplicate_in_file']);
            $isIncluded = ! empty($raw['include']);

            if (! $isIncluded) {
                if ($isDuplicate) {
                    $duplicateCount++;
                    $novelties[] = [
                        'line_number' => $lineNumber,
                        'tracking_number' => $tracking !== '' ? $tracking : '—',
                        'type' => ! empty($raw['duplicate_in_db']) ? 'duplicate_db' : 'duplicate_file',
                        'detail' => (string) ($raw['attention_note'] ?? 'Guía duplicada omitida automáticamente.'),
                    ];
                } else {
                    $skippedCount++;
                    $novelties[] = [
                        'line_number' => $lineNumber,
                        'tracking_number' => $tracking !== '' ? $tracking : '—',
                        'type' => 'skipped_by_operator',
                        'detail' => 'Fila excluida manualmente por el operador.',
                    ];
                }

                continue;
            }

            if ($isDuplicate) {
                throw ValidationException::withMessages([
                    'rows' => "La guía {$tracking} (línea {$lineNumber}) es un duplicado y no puede incluirse en el lote.",
                ]);
            }

            if (empty($raw['client_id'])) {
                throw ValidationException::withMessages([
                    'rows' => "La guía {$tracking} (línea {$lineNumber}) no tiene cliente asignado. Selecciónalo en línea o desmarca la fila.",
                ]);
            }

            if (empty($raw['client_confirmed'])) {
                throw ValidationException::withMessages([
                    'rows' => "La guía {$tracking} (línea {$lineNumber}) tiene un cliente sugerido pendiente por confirmar.",
                ]);
            }

            $normalized = [
                'tracking_number' => $tracking,
                'received_at' => (string) ($raw['received_at_iso'] ?? $raw['received_at'] ?? now()->format('Y-m-d')),
                'boxes_count' => (int) ($raw['boxes_count'] ?? 1),
                'weight_lb' => ($raw['weight_lb'] ?? '') !== '' ? $raw['weight_lb'] : 0,
                'rate_per_lb_usd' => ($raw['rate_per_lb_usd'] ?? '') !== '' ? $raw['rate_per_lb_usd'] : 0,
                'insurance_usd' => ($raw['insurance_usd'] ?? '') !== '' ? $raw['insurance_usd'] : 0,
                'repack_usd' => ($raw['repack_usd'] ?? '') !== '' ? $raw['repack_usd'] : 0,
                'reshipping_usd' => ($raw['reshipping_usd'] ?? '') !== '' ? $raw['reshipping_usd'] : 0,
                'client_id' => (int) $raw['client_id'],
            ];

            $validator = Validator::make($normalized, [
                'tracking_number' => ['required', 'string', 'min:4', 'max:100', 'regex:/^[A-Z0-9\-_]+$/'],
                'boxes_count' => ['required', 'integer', 'min:1', 'max:999'],
                'weight_lb' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
                'rate_per_lb_usd' => ['required', 'numeric', 'min:0', 'max:9999.99'],
                'insurance_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'repack_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'reshipping_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'client_id' => ['required', 'integer', 'min:1'],
            ]);

            if ($validator->fails()) {
                $firstMsg = $validator->errors()->first();

                throw ValidationException::withMessages([
                    'rows' => "Error en guía {$tracking} (línea {$lineNumber}): {$firstMsg}",
                ]);
            }

            if (isset($seenIncludedTrackings[$tracking])) {
                throw ValidationException::withMessages([
                    'rows' => "La guía {$tracking} aparece duplicada entre las filas seleccionadas.",
                ]);
            }

            $seenIncludedTrackings[$tracking] = true;

            $sender = isset($raw['sender_name']) && trim((string) $raw['sender_name']) !== ''
                ? trim((string) $raw['sender_name'])
                : null;
            $carrier = isset($raw['carrier']) && trim((string) $raw['carrier']) !== ''
                ? trim((string) $raw['carrier'])
                : null;
            $externalRecipient = isset($raw['external_recipient']) && trim((string) $raw['external_recipient']) !== ''
                ? trim((string) $raw['external_recipient'])
                : null;
            $contentDesc = isset($raw['content_description']) && trim((string) $raw['content_description']) !== ''
                ? trim((string) $raw['content_description'])
                : null;
            $destinationCityCo = isset($raw['destination_city_co']) && trim((string) $raw['destination_city_co']) !== ''
                ? trim((string) $raw['destination_city_co'])
                : null;

            $included[] = [
                'line_number' => $lineNumber,
                'tracking_number' => $tracking,
                'received_at' => $normalized['received_at'],
                'boxes_count' => $normalized['boxes_count'],
                'weight_lb' => round((float) $normalized['weight_lb'], 2),
                'sender_name' => $sender,
                'carrier' => $carrier,
                'external_recipient' => $externalRecipient,
                'destination_city_co' => $destinationCityCo,
                'content_description' => $contentDesc,
                'client_id' => $normalized['client_id'],
                'rate_per_lb_usd' => round((float) $normalized['rate_per_lb_usd'], 2),
                'insurance_usd' => round((float) $normalized['insurance_usd'], 2),
                'repack_usd' => round((float) $normalized['repack_usd'], 2),
                'reshipping_usd' => round((float) $normalized['reshipping_usd'], 2),
            ];
        }

        return [$included, $novelties, $duplicateCount, $skippedCount];
    }

    private function resolveWarehouse(?int $warehouseId): ?Warehouse
    {
        if ($warehouseId !== null) {
            return Warehouse::query()->active()->find($warehouseId) ?? Warehouse::resolveDefault();
        }

        return app(ActiveWarehouseService::class)->resolveForReception();
    }

    private function parseReceivedTimestamp(string $dateStr, Carbon $fallback): Carbon
    {
        try {
            $parsed = Carbon::parse($dateStr);

            return str_contains($dateStr, ':')
                ? $parsed
                : $parsed->setTimeFrom($fallback);
        } catch (Throwable) {
            return $fallback;
        }
    }

    /**
     * @param  class-string  $modelClass
     */
    private function generateNextCode(
        string $modelClass,
        string $column,
        string $prefix,
        string $lockName,
        bool $usesSoftDeletes,
    ): string {
        $connection = DB::connection();

        $compute = static function () use ($modelClass, $column, $prefix, $usesSoftDeletes): string {
            $query = $usesSoftDeletes ? $modelClass::withTrashed() : $modelClass::query();

            $latestCode = $query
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
