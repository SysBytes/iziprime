<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PackageResource\Pages;

use App\Filament\Portal\Resources\PackageResource;
use App\Filament\Portal\Resources\ShipmentResource;
use App\Models\Package;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPackage extends ViewRecord
{
    protected static string $resource = PackageResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_colombia_shipment')
                ->label('Ver Despacho a Colombia')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof Package && PackageResource::resolveLinkedShipment($this->record) !== null)
                ->url(fn (): string => ShipmentResource::getUrl('view', [
                    'record' => PackageResource::resolveLinkedShipment($this->record),
                ])),
        ];
    }
}
