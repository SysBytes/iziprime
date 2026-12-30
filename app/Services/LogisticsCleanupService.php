<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ConsolidationStatus;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LogisticsCleanupService
{
    /**
     * Limpia/revierte una o varias facturas (Liquidations) dentro de DB::transaction.
     * - Si $deletePackages es false: elimina facturas, despachos no entregados y consolidaciones huérfanas y devuelve las guías a estado "En Bodega".
     * - Si $deletePackages es true: elimina permanentemente facturas, despachos no entregados, consolidaciones y también las guías asociadas (liberando tracking en MySQL).
     *
     * @param  list<int|string>  $liquidationIds
     * @return array{
     *     liquidations_deleted: int,
     *     consolidations_deleted: int,
     *     shipments_deleted: int,
     *     packages_released: int,
     *     packages_deleted: int
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function cleanLiquidations(
        array $liquidationIds,
        User $operator,
        bool $deletePackages = false,
    ): array {
        $this->authorizeOperator($operator);

        $ids = $this->normalizeIds($liquidationIds);
        if ($ids === []) {
            throw ValidationException::withMessages([
                'liquidations' => 'Selecciona al menos una factura válida para limpiar.',
            ]);
        }

        return DB::transaction(function () use ($ids, $operator, $deletePackages): array {
            /** @var Collection<int, Liquidation> $liquidations */
            $liquidations = Liquidation::withTrashed()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            if ($liquidations->isEmpty()) {
                throw ValidationException::withMessages([
                    'liquidations' => 'Las facturas seleccionadas ya no existen.',
                ]);
            }

            $this->assertLiquidationsCanBeCleaned($liquidations);

            $liqIds = $liquidations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $consolidationIds = $liquidations
                ->pluck('consolidation_id')
                ->filter(static fn (mixed $id): bool => $id !== null)
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $directPackageIds = $liquidations
                ->filter(static fn (Liquidation $liq): bool => $liq->consolidation_id === null && $liq->package_id !== null)
                ->pluck('package_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            /** @var Collection<int, Consolidation> $consolidations */
            $consolidations = $consolidationIds !== []
                ? Consolidation::withTrashed()->whereIn('id', $consolidationIds)->lockForUpdate()->get()
                : new Collection;

            $this->assertConsolidationsCanBeCleaned($consolidations);

            $packages = $this->lockRelatedPackages($consolidationIds, $directPackageIds);
            $this->assertPackagesCanBeCleaned($packages);
            $pkgIds = $packages->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $shipments = $this->lockRelatedShipments(
                liquidationIds: $liqIds,
                consolidationIds: $consolidationIds,
                packageIds: $pkgIds,
            );
            $this->assertShipmentsCanBeCleaned($shipments);
            $shipmentsDeleted = $this->forceDeleteShipments($shipments);

            $liquidationsDeleted = 0;
            foreach ($liquidations as $liq) {
                $liq->forceDelete();
                $liquidationsDeleted++;
            }

            $orphanedConsolidations = $consolidations->filter(
                static fn (Consolidation $con): bool => ! Liquidation::withTrashed()
                    ->where('consolidation_id', $con->getKey())
                    ->exists(),
            )->values();

            $orphanedConsolidationIds = $orphanedConsolidations
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $orphanedDirectPackageIds = array_values(array_filter(
                $directPackageIds,
                static fn (int $pkgId): bool => ! Liquidation::withTrashed()
                    ->where('package_id', $pkgId)
                    ->exists(),
            ));

            $affectedPackages = $packages->filter(
                static fn (Package $pkg): bool => ($pkg->consolidation_id !== null && in_array((int) $pkg->consolidation_id, $orphanedConsolidationIds, true))
                    || in_array((int) $pkg->getKey(), $orphanedDirectPackageIds, true),
            )->values();

            if ($orphanedConsolidationIds !== []) {
                ShipmentEvent::query()->whereIn('consolidation_id', $orphanedConsolidationIds)->delete();
            }

            [$packagesReleased, $packagesDeleted] = $this->releaseOrDeletePackages(
                packages: $affectedPackages,
                operator: $operator,
                deletePackages: $deletePackages,
                releaseDescription: "Factura revertida por {$operator->name}; guía devuelta a estado En Bodega para nueva facturación.",
            );

            $consolidationsDeleted = 0;
            foreach ($orphanedConsolidations as $con) {
                $con->forceDelete();
                $consolidationsDeleted++;
            }

            return [
                'liquidations_deleted' => $liquidationsDeleted,
                'consolidations_deleted' => $consolidationsDeleted,
                'shipments_deleted' => $shipmentsDeleted,
                'packages_released' => $packagesReleased,
                'packages_deleted' => $packagesDeleted,
            ];
        }, attempts: 5);
    }

    /**
     * Limpia/revierte consolidaciones y sus facturas pendientes vinculadas dentro de DB::transaction.
     *
     * @param  list<int|string>  $consolidationIds
     * @return array{
     *     liquidations_deleted: int,
     *     consolidations_deleted: int,
     *     shipments_deleted: int,
     *     packages_released: int,
     *     packages_deleted: int
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function cleanConsolidations(
        array $consolidationIds,
        User $operator,
        bool $deletePackages = false,
    ): array {
        $this->authorizeOperator($operator);

        $ids = $this->normalizeIds($consolidationIds);
        if ($ids === []) {
            throw ValidationException::withMessages([
                'consolidations' => 'Selecciona al menos una consolidación válida para limpiar.',
            ]);
        }

        return DB::transaction(function () use ($ids, $operator, $deletePackages): array {
            /** @var Collection<int, Consolidation> $consolidations */
            $consolidations = Consolidation::withTrashed()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            if ($consolidations->isEmpty()) {
                throw ValidationException::withMessages([
                    'consolidations' => 'Las consolidaciones seleccionadas ya no existen.',
                ]);
            }

            $this->assertConsolidationsCanBeCleaned($consolidations);

            $conIds = $consolidations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            /** @var Collection<int, Liquidation> $liquidations */
            $liquidations = Liquidation::withTrashed()
                ->whereIn('consolidation_id', $conIds)
                ->lockForUpdate()
                ->get();

            $this->assertLiquidationsCanBeCleaned($liquidations);
            $liqIds = $liquidations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $packages = $this->lockRelatedPackages($conIds, []);
            $this->assertPackagesCanBeCleaned($packages);
            $pkgIds = $packages->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $shipments = $this->lockRelatedShipments(
                liquidationIds: $liqIds,
                consolidationIds: $conIds,
                packageIds: $pkgIds,
            );
            $this->assertShipmentsCanBeCleaned($shipments);
            $shipmentsDeleted = $this->forceDeleteShipments($shipments);

            $liquidationsDeleted = 0;
            foreach ($liquidations as $liq) {
                $liq->forceDelete();
                $liquidationsDeleted++;
            }

            ShipmentEvent::query()->whereIn('consolidation_id', $conIds)->delete();

            [$packagesReleased, $packagesDeleted] = $this->releaseOrDeletePackages(
                packages: $packages,
                operator: $operator,
                deletePackages: $deletePackages,
                releaseDescription: "Consolidación revertida por {$operator->name}; guía devuelta a estado En Bodega.",
            );

            $consolidationsDeleted = 0;
            foreach ($consolidations as $con) {
                $con->forceDelete();
                $consolidationsDeleted++;
            }

            return [
                'liquidations_deleted' => $liquidationsDeleted,
                'consolidations_deleted' => $consolidationsDeleted,
                'shipments_deleted' => $shipmentsDeleted,
                'packages_released' => $packagesReleased,
                'packages_deleted' => $packagesDeleted,
            ];
        }, attempts: 5);
    }

    /**
     * Revierte un lote completo de importación (`GuideImportBatch`), limpiando sus despachos no entregados,
     * facturas, consolidaciones, paquetes (o devolviéndolos a En Bodega) y el registro del lote.
     *
     * @return array{
     *     liquidations_deleted: int,
     *     consolidations_deleted: int,
     *     shipments_deleted: int,
     *     packages_released: int,
     *     packages_deleted: int
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function rollbackImportBatch(
        GuideImportBatch $batch,
        User $operator,
        bool $deletePackages = true,
    ): array {
        $this->authorizeOperator($operator);

        return DB::transaction(function () use ($batch, $operator, $deletePackages): array {
            $lockedBatch = GuideImportBatch::query()
                ->lockForUpdate()
                ->find($batch->getKey());

            if (! $lockedBatch instanceof GuideImportBatch) {
                throw ValidationException::withMessages([
                    'batch' => 'El lote seleccionado ya fue eliminado.',
                ]);
            }

            $items = is_array($lockedBatch->imported_items) ? $lockedBatch->imported_items : [];

            $liquidationCodes = $this->extractItemStrings($items, 'liquidation_code');
            $consolidationCodes = $this->extractItemStrings($items, 'consolidation_code');
            $shipmentCodes = $this->extractItemStrings($items, 'shipment_code');
            $warehouseCodes = $this->extractItemStrings($items, 'warehouse_code');
            $trackingNumbers = $this->extractItemStrings($items, 'tracking_number');

            /** @var Collection<int, Consolidation> $consolidations */
            $consolidations = $consolidationCodes !== []
                ? Consolidation::withTrashed()->whereIn('code', $consolidationCodes)->lockForUpdate()->get()
                : new Collection;

            $this->assertConsolidationsCanBeCleaned($consolidations);
            $conIds = $consolidations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            /** @var Collection<int, Liquidation> $liquidations */
            $liquidations = ($liquidationCodes !== [] || $conIds !== [])
                ? Liquidation::withTrashed()
                    ->where(static function (Builder $query) use ($liquidationCodes, $conIds): void {
                        if ($liquidationCodes !== []) {
                            $query->whereIn('code', $liquidationCodes);
                        }
                        if ($conIds !== []) {
                            $query->orWhereIn('consolidation_id', $conIds);
                        }
                    })
                    ->lockForUpdate()
                    ->get()
                : new Collection;

            $this->assertLiquidationsCanBeCleaned($liquidations);
            $liqIds = $liquidations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            /** @var Collection<int, Package> $packages */
            $packages = ($warehouseCodes !== [] || $trackingNumbers !== [] || $conIds !== [])
                ? Package::withTrashed()
                    ->where(static function (Builder $query) use ($warehouseCodes, $trackingNumbers, $conIds): void {
                        if ($warehouseCodes !== []) {
                            $query->whereIn('warehouse_code', $warehouseCodes);
                        }
                        if ($trackingNumbers !== []) {
                            $query->orWhereIn('tracking_number', $trackingNumbers);
                        }
                        if ($conIds !== []) {
                            $query->orWhereIn('consolidation_id', $conIds);
                        }
                    })
                    ->lockForUpdate()
                    ->get()
                : new Collection;

            $this->assertPackagesCanBeCleaned($packages);
            $pkgIds = $packages->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $shipments = $this->lockRelatedShipments(
                liquidationIds: $liqIds,
                consolidationIds: $conIds,
                packageIds: $pkgIds,
                shipmentCodes: $shipmentCodes,
                trackingNumbers: $trackingNumbers,
            );
            $this->assertShipmentsCanBeCleaned($shipments);
            $shipmentsDeleted = $this->forceDeleteShipments($shipments);

            $liquidationsDeleted = 0;
            foreach ($liquidations as $liq) {
                $liq->forceDelete();
                $liquidationsDeleted++;
            }

            if ($conIds !== []) {
                ShipmentEvent::query()->whereIn('consolidation_id', $conIds)->delete();
            }

            [$packagesReleased, $packagesDeleted] = $this->releaseOrDeletePackages(
                packages: $packages,
                operator: $operator,
                deletePackages: $deletePackages,
                releaseDescription: "Lote {$lockedBatch->code} revertido por {$operator->name}; guía devuelta a estado En Bodega.",
            );

            $consolidationsDeleted = 0;
            foreach ($consolidations as $con) {
                $con->forceDelete();
                $consolidationsDeleted++;
            }

            $lockedBatch->delete();

            return [
                'liquidations_deleted' => $liquidationsDeleted,
                'consolidations_deleted' => $consolidationsDeleted,
                'shipments_deleted' => $shipmentsDeleted,
                'packages_released' => $packagesReleased,
                'packages_deleted' => $packagesDeleted,
            ];
        }, attempts: 5);
    }

    /**
     * Elimina permanentemente paquetes sueltos (Por Asociar o En Bodega) que aún no pertenecen a una factura o despacho.
     *
     * @param  list<int|string>  $packageIds
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function deleteLoosePackages(array $packageIds, User $operator): int
    {
        $this->authorizeOperator($operator);

        $ids = $this->normalizeIds($packageIds);
        if ($ids === []) {
            throw ValidationException::withMessages([
                'packages' => 'Selecciona al menos un paquete para eliminar.',
            ]);
        }

        return DB::transaction(function () use ($ids): int {
            /** @var Collection<int, Package> $packages */
            $packages = Package::withTrashed()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            if ($packages->isEmpty()) {
                throw ValidationException::withMessages([
                    'packages' => 'Los paquetes seleccionados ya no existen.',
                ]);
            }

            foreach ($packages as $pkg) {
                if (
                    $pkg->consolidation_id !== null
                    || $pkg->liquidations()->withTrashed()->exists()
                    || $pkg->shipments()->withTrashed()->exists()
                ) {
                    throw ValidationException::withMessages([
                        'packages' => "La guía {$pkg->tracking_number} ({$pkg->warehouse_code}) pertenece a una factura, consolidación o despacho. Limpia primero su factura en el módulo de Liquidaciones.",
                    ]);
                }
            }

            $this->assertPackagesCanBeCleaned($packages);

            $prealertIds = $packages
                ->pluck('prealert_id')
                ->filter(static fn (mixed $id): bool => $id !== null)
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $pkgIds = $packages->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            ShipmentEvent::query()->whereIn('package_id', $pkgIds)->delete();

            $deleted = 0;
            foreach ($packages as $pkg) {
                $pkg->forceDelete();
                $deleted++;
            }

            if ($prealertIds !== []) {
                Prealert::query()
                    ->whereIn('id', $prealertIds)
                    ->update([
                        'status' => LogisticsStatus::Prealertado->value,
                        'matched_at' => null,
                    ]);
            }

            return $deleted;
        }, attempts: 5);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeOperator(User $operator): void
    {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden ejecutar procesos de limpieza.');
        }
    }

    /**
     * @param  Collection<int, Liquidation>  $liquidations
     *
     * @throws ValidationException
     */
    private function assertLiquidationsCanBeCleaned(Collection $liquidations): void
    {
        foreach ($liquidations as $liq) {
            if ($liq->payment_status === PaymentStatus::Pagado) {
                throw ValidationException::withMessages([
                    'liquidations' => "La factura {$liq->code} figura como Pagada. Cámbiala primero a Pendiente si realmente deseas eliminarla.",
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Consolidation>  $consolidations
     *
     * @throws ValidationException
     */
    private function assertConsolidationsCanBeCleaned(Collection $consolidations): void
    {
        foreach ($consolidations as $con) {
            if ($con->status === ConsolidationStatus::Entregada) {
                throw ValidationException::withMessages([
                    'consolidations' => "La consolidación {$con->code} ya figura como Entregada y no puede revertirse.",
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Package>  $packages
     *
     * @throws ValidationException
     */
    private function assertPackagesCanBeCleaned(Collection $packages): void
    {
        foreach ($packages as $pkg) {
            if ($pkg->status === LogisticsStatus::Entregado) {
                throw ValidationException::withMessages([
                    'packages' => "La guía {$pkg->tracking_number} ({$pkg->warehouse_code}) ya figura como Entregada y no puede eliminarse.",
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Shipment>  $shipments
     *
     * @throws ValidationException
     */
    private function assertShipmentsCanBeCleaned(Collection $shipments): void
    {
        foreach ($shipments as $shp) {
            if ($shp->status === ShipmentStatus::Entregado) {
                $guideLabel = $shp->tracking_number ?: $shp->code;

                throw ValidationException::withMessages([
                    'shipments' => "La guía despachada {$guideLabel} ({$shp->code}) ya figura como Entregada y no puede revertirse.",
                ]);
            }
        }
    }

    /**
     * @param  list<int>  $liquidationIds
     * @param  list<int>  $consolidationIds
     * @param  list<int>  $packageIds
     * @param  list<string>  $shipmentCodes
     * @param  list<string>  $trackingNumbers
     * @return Collection<int, Shipment>
     */
    private function lockRelatedShipments(
        array $liquidationIds = [],
        array $consolidationIds = [],
        array $packageIds = [],
        array $shipmentCodes = [],
        array $trackingNumbers = [],
    ): Collection {
        if (
            $liquidationIds === []
            && $consolidationIds === []
            && $packageIds === []
            && $shipmentCodes === []
            && $trackingNumbers === []
        ) {
            return new Collection;
        }

        return Shipment::withTrashed()
            ->where(static function (Builder $query) use (
                $liquidationIds,
                $consolidationIds,
                $packageIds,
                $shipmentCodes,
                $trackingNumbers,
            ): void {
                if ($liquidationIds !== []) {
                    $query->orWhereIn('liquidation_id', $liquidationIds);
                }
                if ($consolidationIds !== []) {
                    $query->orWhereIn('consolidation_id', $consolidationIds);
                }
                if ($packageIds !== []) {
                    $query->orWhereIn('package_id', $packageIds);
                }
                if ($shipmentCodes !== []) {
                    $query->orWhereIn('code', $shipmentCodes);
                }
                if ($trackingNumbers !== []) {
                    $query->orWhereIn('tracking_number', $trackingNumbers);
                }
            })
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Shipment>  $shipments
     */
    private function forceDeleteShipments(Collection $shipments): int
    {
        if ($shipments->isEmpty()) {
            return 0;
        }

        $shipmentIds = $shipments->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        ShipmentEvent::query()->whereIn('shipment_id', $shipmentIds)->delete();

        $deleted = 0;
        foreach ($shipments as $shp) {
            $shp->forceDelete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * @param  list<int>  $consolidationIds
     * @param  list<int>  $directPackageIds
     * @return Collection<int, Package>
     */
    private function lockRelatedPackages(array $consolidationIds, array $directPackageIds): Collection
    {
        if ($consolidationIds === [] && $directPackageIds === []) {
            return new Collection;
        }

        return Package::withTrashed()
            ->where(static function (Builder $query) use ($consolidationIds, $directPackageIds): void {
                if ($consolidationIds !== []) {
                    $query->whereIn('consolidation_id', $consolidationIds);
                }
                if ($directPackageIds !== []) {
                    $query->orWhereIn('id', $directPackageIds);
                }
            })
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Package>  $packages
     * @return array{0: int, 1: int} [releasedCount, deletedCount]
     */
    private function releaseOrDeletePackages(
        Collection $packages,
        User $operator,
        bool $deletePackages,
        string $releaseDescription,
    ): array {
        if ($packages->isEmpty()) {
            return [0, 0];
        }

        $prealertIds = $packages
            ->pluck('prealert_id')
            ->filter(static fn (mixed $id): bool => $id !== null)
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($deletePackages) {
            $pkgIds = $packages->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            ShipmentEvent::query()->whereIn('package_id', $pkgIds)->delete();

            $deleted = 0;
            foreach ($packages as $pkg) {
                $pkg->forceDelete();
                $deleted++;
            }

            if ($prealertIds !== []) {
                Prealert::query()
                    ->whereIn('id', $prealertIds)
                    ->update([
                        'status' => LogisticsStatus::Prealertado->value,
                        'matched_at' => null,
                    ]);
            }

            return [0, $deleted];
        }

        $released = 0;
        $now = now();

        foreach ($packages as $pkg) {
            if ($pkg->trashed()) {
                $pkg->restore();
            }

            $targetStatus = $pkg->user_id !== null
                ? LogisticsStatus::EnBodega
                : LogisticsStatus::PorAsociar;

            $pkg->forceFill([
                'consolidation_id' => null,
                'status' => $targetStatus,
                'dispatched_at' => null,
                'delivered_at' => null,
            ])->save();

            ShipmentEvent::query()->create([
                'package_id' => $pkg->getKey(),
                'prealert_id' => $pkg->prealert_id,
                'recorded_by' => $operator->getKey(),
                'status' => $targetStatus,
                'tracking_number' => $pkg->tracking_number,
                'carrier' => $pkg->carrier,
                'location' => 'Bodega EE. UU.',
                'description' => $releaseDescription,
                'is_public' => false,
                'occurred_at' => $now,
            ]);

            $released++;
        }

        if ($prealertIds !== []) {
            Prealert::query()
                ->whereIn('id', $prealertIds)
                ->update([
                    'status' => LogisticsStatus::EnBodega->value,
                ]);
        }

        return [$released, 0];
    }

    /**
     * @param  list<int|string>  $rawIds
     * @return list<int>
     */
    private function normalizeIds(array $rawIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $rawIds),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function extractItemStrings(array $items, string $key): array
    {
        $values = [];

        foreach ($items as $item) {
            if (is_array($item) && isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                $values[] = trim($item[$key]);
            }
        }

        return array_values(array_unique($values));
    }
}
