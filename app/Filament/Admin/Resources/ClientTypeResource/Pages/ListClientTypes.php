<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ClientTypeResource\Pages;

use App\Filament\Admin\Resources\ClientTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListClientTypes extends ListRecords
{
    protected static string $resource = ClientTypeResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nuevo tipo de cliente')
                ->icon('heroicon-o-plus'),
        ];
    }
}
