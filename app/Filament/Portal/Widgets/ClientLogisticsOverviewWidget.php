<?php

declare(strict_types=1);

namespace App\Filament\Portal\Widgets;

use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Portal\Resources\PackageResource;
use App\Filament\Portal\Resources\PrealertResource;
use App\Filament\Portal\Resources\ShipmentResource;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ClientLogisticsOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $userId = auth()->id();

        if ($userId === null) {
            return [];
        }

        $clientId = (int) $userId;

        $pendingPrealerts = Prealert::query()
            ->forUser($clientId)
            ->where('status', LogisticsStatus::Prealertado->value)
            ->count();

        $inWarehouseOrConsolidated = Package::query()
            ->forUser($clientId)
            ->whereIn('status', [
                LogisticsStatus::EnBodega->value,
                LogisticsStatus::Consolidado->value,
            ])
            ->count();

        $inTransitShipments = Shipment::query()
            ->forUser($clientId)
            ->inTransit()
            ->count();

        $deliveredShipments = Shipment::query()
            ->forUser($clientId)
            ->where('status', ShipmentStatus::Entregado->value)
            ->count();

        return [
            Stat::make('Prealertas Pendientes', (string) $pendingPrealerts)
                ->description('Compras esperando arribo en Miami')
                ->descriptionIcon('heroicon-m-bell-alert')
                ->color('gray')
                ->url(PrealertResource::getUrl('index')),

            Stat::make('En Bodega / Consolidadas', (string) $inWarehouseOrConsolidated)
                ->description('Guías recibidas y procesadas')
                ->descriptionIcon('heroicon-m-squares-plus')
                ->color('indigo')
                ->url(PackageResource::getUrl('index')),

            Stat::make('Despachos hacia Colombia', (string) $inTransitShipments)
                ->description('En tránsito internacional o reparto')
                ->descriptionIcon('heroicon-m-paper-airplane')
                ->color('success')
                ->url(ShipmentResource::getUrl('index')),

            Stat::make('Envíos Entregados', (string) $deliveredShipments)
                ->description('Recibidos en tu dirección en Colombia')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success')
                ->url(ShipmentResource::getUrl('index')),
        ];
    }
}
