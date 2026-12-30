<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Enums\LogisticsStatus;
use App\Filament\Admin\Pages\ScanPackagePage;
use App\Filament\Admin\Resources\ClientResource;
use App\Filament\Admin\Resources\PackageResource;
use App\Models\Package;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class WarehouseStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega());
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $warehouseService = app(ActiveWarehouseService::class);
        $activeWarehouse = $warehouseService->active();
        $warehouseId = $activeWarehouse?->getKey();
        $warehouseLabel = $activeWarehouse?->shortLabel() ?? 'Todas las bodegas';

        $receivedToday = Package::query()
            ->forWarehouse($warehouseId)
            ->whereDate('received_at', today())
            ->count();

        $inWarehouse = Package::query()
            ->forWarehouse($warehouseId)
            ->status(LogisticsStatus::EnBodega)
            ->count();

        $unassociated = Package::query()
            ->forWarehouse($warehouseId)
            ->unassociated()
            ->count();

        $activeClients = User::query()
            ->clientes()
            ->active()
            ->count();

        $user = auth()->user();
        $scannerEnabled = app(OperationalSettingsService::class)->warehouseScannerEnabled();

        return [
            Stat::make('Recibidos Hoy', (string) $receivedToday)
                ->description("Ingresos en {$warehouseLabel}")
                ->descriptionIcon('heroicon-m-inbox-arrow-down')
                ->color('blue')
                ->url($scannerEnabled ? ScanPackagePage::getUrl() : null),

            Stat::make('En Bodega', (string) $inWarehouse)
                ->description("Listos para consolidar · {$warehouseLabel}")
                ->descriptionIcon('heroicon-m-building-storefront')
                ->color('blue')
                ->url($scannerEnabled ? PackageResource::getUrl('index', ['activeTab' => 'en_bodega']) : null),

            Stat::make('Por Asociar', (string) $unassociated)
                ->description($unassociated > 0 ? 'Requieren asignar cliente' : 'Sin paquetes pendientes')
                ->descriptionIcon($unassociated > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($unassociated > 0 ? 'warning' : 'success')
                ->url($scannerEnabled ? PackageResource::getUrl('index', ['activeTab' => 'por_asociar']) : null),

            Stat::make('Clientes Activos', (string) $activeClients)
                ->description('Casilleros habilitados')
                ->descriptionIcon('heroicon-m-users')
                ->color('indigo')
                ->url($user instanceof User && $user->isAdmin() ? ClientResource::getUrl('index') : null),
        ];
    }
}
