<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PrealertResource\Pages;

use App\Actions\Prealerts\PrealertAction;
use App\Filament\Portal\Resources\PrealertResource;
use App\Models\Prealert;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class EditPrealert extends EditRecord
{
    protected static string $resource = PrealertResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Ver trazabilidad')
                ->icon('heroicon-o-eye'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $record instanceof Prealert) {
            throw new RuntimeException('Operación no autorizada.');
        }

        return app(PrealertAction::class)->update($record, $user, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Prealerta actualizada correctamente';
    }
}
