<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PrealertResource\Pages;

use App\Filament\Portal\Resources\PrealertResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPrealerts extends ListRecords
{
    protected static string $resource = PrealertResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nueva prealerta')
                ->icon('heroicon-o-plus'),
        ];
    }
}
