<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ClientTypeResource\Pages;

use App\Filament\Admin\Resources\ClientTypeResource;
use App\Models\ClientType;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateClientType extends CreateRecord
{
    protected static string $resource = ClientTypeResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(static function () use ($data): ClientType {
            if (! empty($data['is_default'])) {
                ClientType::query()->update(['is_default' => false]);
            }

            return ClientType::query()->create($data);
        });
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
