<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PrealertResource\Pages;

use App\Filament\Portal\Resources\PrealertResource;
use App\Models\Prealert;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPrealert extends ViewRecord
{
    protected static string $resource = PrealertResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()
                ->label('Editar prealerta')
                ->icon('heroicon-o-pencil-square')
                ->visible(fn (): bool => $this->record instanceof Prealert && $this->record->isEditableByClient()),
        ];
    }
}
