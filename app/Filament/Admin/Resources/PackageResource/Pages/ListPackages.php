<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PackageResource\Pages;

use App\Enums\LogisticsStatus;
use App\Filament\Admin\Pages\ScanPackagePage;
use App\Filament\Admin\Resources\PackageResource;
use App\Models\Package;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPackages extends ListRecords
{
    protected static string $resource = PackageResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('open_scanner')
                ->label('Abrir Escáner de Bodega')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->visible(static fn (): bool => app(OperationalSettingsService::class)->warehouseScannerEnabled())
                ->url(ScanPackagePage::getUrl()),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return [
            'todos' => Tab::make('Todos')
                ->icon('heroicon-m-squares-2x2')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->count()),

            'en_bodega' => Tab::make('En Bodega')
                ->icon('heroicon-m-building-storefront')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->inWarehouse()->count())
                ->badgeColor('blue')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::EnBodega->value)),

            'por_asociar' => Tab::make('Por Asociar')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->unassociated()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->unassociated()),

            'consolidado' => Tab::make('Consolidado')
                ->icon('heroicon-m-squares-plus')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->status(LogisticsStatus::Consolidado)->count())
                ->badgeColor('indigo')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::Consolidado->value)),

            'despachado' => Tab::make('Despachado')
                ->icon('heroicon-m-paper-airplane')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->status(LogisticsStatus::Despachado)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::Despachado->value)),

            'entregado' => Tab::make('Entregado')
                ->icon('heroicon-m-check-badge')
                ->badge(static fn (): int => Package::query()->forWarehouse($warehouseId)->status(LogisticsStatus::Entregado)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::Entregado->value)),
        ];
    }
}
