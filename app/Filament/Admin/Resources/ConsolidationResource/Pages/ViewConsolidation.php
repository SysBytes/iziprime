<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ConsolidationResource\Pages;

use App\Enums\ConsolidationStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\ConsolidationResource;
use App\Filament\Admin\Resources\LiquidationResource;
use App\Filament\Admin\Resources\ShipmentResource;
use App\Models\Consolidation;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewConsolidation extends ViewRecord
{
    protected static string $resource = ConsolidationResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('dispatch_shipment')
                ->label('Despachar a Colombia')
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->visible(fn (): bool => $this->record instanceof Consolidation
                    && in_array($this->record->status, [ConsolidationStatus::Consolidada, ConsolidationStatus::Liquidada], true)
                    && $this->record->latestLiquidation !== null
                    && ! $this->record->shipments()->where('status', '!=', ShipmentStatus::Devuelto->value)->exists())
                ->url(fn (): string => ShipmentResource::getUrl('create', [
                    'consolidation_id' => $this->record->getKey(),
                ])),

            Actions\Action::make('open_liquidation')
                ->label('Editar Liquidación / Pago')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof Consolidation && $this->record->latestLiquidation !== null)
                ->url(fn (): string => LiquidationResource::getUrl('edit', [
                    'record' => $this->record->latestLiquidation,
                ])),
        ];
    }
}
