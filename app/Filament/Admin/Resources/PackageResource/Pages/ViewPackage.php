<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PackageResource\Pages;

use App\Filament\Admin\Resources\PackageResource;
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
            PackageResource::makeHeaderAssignClientAction(),

            Actions\EditAction::make()
                ->label('Editar medidas y notas')
                ->icon('heroicon-o-pencil-square'),
        ];
    }
}
