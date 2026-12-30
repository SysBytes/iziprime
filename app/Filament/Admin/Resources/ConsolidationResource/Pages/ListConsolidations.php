<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ConsolidationResource\Pages;

use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\ConsolidationResource;
use App\Models\Consolidation;
use App\Services\ActiveWarehouseService;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListConsolidations extends ListRecords
{
    protected static string $resource = ConsolidationResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nueva consolidación')
                ->icon('heroicon-o-plus'),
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
                ->badge(static fn (): int => Consolidation::query()->forWarehouse($warehouseId)->count()),

            'pendientes_pago' => Tab::make('Pago Pendiente')
                ->icon('heroicon-m-clock')
                ->badge(static fn (): int => Consolidation::query()
                    ->forWarehouse($warehouseId)
                    ->whereHas('latestLiquidation', static fn (Builder $query): Builder => $query->where('payment_status', PaymentStatus::Pendiente->value))
                    ->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->whereHas(
                    'latestLiquidation',
                    static fn (Builder $subQuery): Builder => $subQuery->where('payment_status', PaymentStatus::Pendiente->value),
                )),

            'pagadas' => Tab::make('Pagadas / Exoneradas')
                ->icon('heroicon-m-check-circle')
                ->badge(static fn (): int => Consolidation::query()
                    ->forWarehouse($warehouseId)
                    ->whereHas('latestLiquidation', static fn (Builder $query): Builder => $query->paidOrExempt())
                    ->count())
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->whereHas(
                    'latestLiquidation',
                    static fn (Builder $subQuery): Builder => $subQuery->paidOrExempt(),
                )),
        ];
    }
}
