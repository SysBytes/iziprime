<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LiquidationResource\Pages;

use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\ConsolidationResource;
use App\Filament\Admin\Resources\LiquidationResource;
use App\Models\Liquidation;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListLiquidations extends ListRecords
{
    protected static string $resource = LiquidationResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('new_consolidation')
                ->label('Consolidar Paquetes')
                ->icon('heroicon-o-squares-plus')
                ->color('primary')
                ->visible(static fn (): bool => app(OperationalSettingsService::class)->ownGuidesEnabled())
                ->url(ConsolidationResource::getUrl('create')),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return [
            'todas' => Tab::make('Todas')
                ->icon('heroicon-m-squares-2x2')
                ->badge(static fn (): int => Liquidation::query()->forWarehouse($warehouseId)->count()),

            'pendientes' => Tab::make('Pendientes')
                ->icon('heroicon-m-clock')
                ->badge(static fn (): int => Liquidation::query()->forWarehouse($warehouseId)->paymentStatus(PaymentStatus::Pendiente)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->paymentStatus(PaymentStatus::Pendiente)),

            'pagadas' => Tab::make('Pagadas')
                ->icon('heroicon-m-check-circle')
                ->badge(static fn (): int => Liquidation::query()->forWarehouse($warehouseId)->paymentStatus(PaymentStatus::Pagado)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->paymentStatus(PaymentStatus::Pagado)),

            'exoneradas' => Tab::make('Exoneradas')
                ->icon('heroicon-m-shield-check')
                ->badge(static fn (): int => Liquidation::query()->forWarehouse($warehouseId)->paymentStatus(PaymentStatus::Exonerado)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->paymentStatus(PaymentStatus::Exonerado)),
        ];
    }
}
