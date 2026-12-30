<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources\PrealertResource\Pages;

use App\Actions\Prealerts\PrealertAction;
use App\Filament\Portal\Resources\PrealertResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreatePrealert extends CreateRecord
{
    protected static string $resource = PrealertResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new RuntimeException('Debes iniciar sesión para registrar una prealerta.');
        }

        return app(PrealertAction::class)->create($user, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Prealerta registrada correctamente';
    }
}
