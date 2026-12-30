<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WarehouseResource\Pages;

use App\Filament\Admin\Resources\WarehouseResource;
use App\Models\Warehouse;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateWarehouse extends CreateRecord
{
    protected static string $resource = WarehouseResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(static function () use ($data): Warehouse {
            if (! empty($data['is_default'])) {
                Warehouse::query()->update(['is_default' => false]);
            }

            return Warehouse::query()->create($data);
        });
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
