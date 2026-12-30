<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ConsolidationResource\Pages;

use App\Actions\Consolidations\ConsolidatePackagesAction;
use App\Filament\Admin\Resources\ConsolidationResource;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateConsolidation extends CreateRecord
{
    protected static string $resource = ConsolidationResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            throw new RuntimeException('Sesión no válida.');
        }

        try {
            return app(ConsolidatePackagesAction::class)->execute(
                clientId: (int) ($data['user_id'] ?? 0),
                packageIds: is_array($data['package_ids'] ?? null) ? $data['package_ids'] : [],
                operator: $operator,
                financialData: [
                    'billable_weight_lb' => $data['billable_weight_lb'] ?? null,
                    'rate_per_lb_usd' => $data['rate_per_lb_usd'] ?? null,
                    'insurance_usd' => $data['insurance_usd'] ?? 0,
                    'repack_usd' => $data['repack_usd'] ?? 0,
                    'reshipping_usd' => $data['reshipping_usd'] ?? 0,
                    'exchange_rate_cop' => $data['exchange_rate_cop'] ?? null,
                    'payment_status' => $data['payment_status'] ?? null,
                    'payment_method' => $data['payment_method'] ?? null,
                    'payment_reference' => $data['payment_reference'] ?? null,
                    'content_description' => $data['content_description'] ?? null,
                    'warehouse_notes' => $data['warehouse_notes'] ?? null,
                ],
                notify: true,
            );
        } catch (ValidationException $exception) {
            $firstError = collect($exception->errors())->flatten()->first()
                ?? 'Revisa los datos de consolidación y liquidación.';

            Notification::make()
                ->title('No se pudo consolidar')
                ->body((string) $firstError)
                ->icon('heroicon-o-exclamation-circle')
                ->danger()
                ->send();

            throw $exception;
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
