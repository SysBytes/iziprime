<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ClientTypeResource\Pages;

use App\Filament\Admin\Resources\ClientTypeResource;
use App\Models\ClientType;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditClientType extends EditRecord
{
    protected static string $resource = ClientTypeResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('Eliminar tipo de cliente'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(static function () use ($record, $data): Model {
            if (! empty($data['is_default'])) {
                ClientType::query()
                    ->whereKeyNot($record->getKey())
                    ->update(['is_default' => false]);
            }

            $record->update($data);

            return $record;
        });
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
