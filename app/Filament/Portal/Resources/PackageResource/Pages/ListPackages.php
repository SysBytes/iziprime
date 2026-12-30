<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PackageResource\Pages;

use App\Enums\LogisticsStatus;
use App\Filament\Portal\Resources\PackageResource;
use App\Filament\Portal\Resources\PrealertResource;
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
            Actions\Action::make('create_prealert')
                ->label('Prealertar Compra')
                ->icon('heroicon-o-bell-alert')
                ->color('primary')
                ->url(PrealertResource::getUrl('create')),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todas')
                ->icon('heroicon-m-squares-2x2'),

            'in_warehouse' => Tab::make('En Bodega')
                ->icon('heroicon-m-building-storefront')
                ->badgeColor('info')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::EnBodega->value)),

            'consolidated' => Tab::make('Consolidadas')
                ->icon('heroicon-m-squares-plus')
                ->badgeColor('indigo')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', LogisticsStatus::Consolidado->value)),

            'dispatched' => Tab::make('En Ruta / Entregadas')
                ->icon('heroicon-m-paper-airplane')
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->whereIn('status', [
                    LogisticsStatus::Despachado->value,
                    LogisticsStatus::Entregado->value,
                ])),
        ];
    }
}
