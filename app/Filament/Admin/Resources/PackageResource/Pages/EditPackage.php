<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PackageResource\Pages;

use App\Filament\Admin\Resources\PackageResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPackage extends EditRecord
{
    protected static string $resource = PackageResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Ver detalle')
                ->icon('heroicon-o-eye'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $length = isset($data['length_in']) && $data['length_in'] !== null ? (float) $data['length_in'] : null;
        $width = isset($data['width_in']) && $data['width_in'] !== null ? (float) $data['width_in'] : null;
        $height = isset($data['height_in']) && $data['height_in'] !== null ? (float) $data['height_in'] : null;

        if ($length !== null && $width !== null && $height !== null) {
            $data['volumetric_weight_lb'] = round(($length * $width * $height) / 166, 2);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
