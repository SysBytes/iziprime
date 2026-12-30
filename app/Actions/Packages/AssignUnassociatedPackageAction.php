<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Enums\LogisticsStatus;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\ShipmentEvent;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssignUnassociatedPackageAction
{
    /**
     * Vincula manualmente un paquete 'por_asociar' a un cliente activo y opcionalmente a una prealerta.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        Package $package,
        int $clientId,
        User $operator,
        ?int $prealertId = null,
        ?string $warehouseNotes = null,
        bool $notify = true,
    ): Package {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden asociar paquetes.');
        }

        $associatedPackage = DB::transaction(function () use (
            $package,
            $clientId,
            $operator,
            $prealertId,
            $warehouseNotes,
        ): Package {
            $lockedPackage = Package::query()
                ->whereKey($package->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPackage->status !== LogisticsStatus::PorAsociar) {
                throw ValidationException::withMessages([
                    'user_id' => "El paquete {$lockedPackage->warehouse_code} no está en estado Por Asociar.",
                ]);
            }

            $client = User::query()
                ->whereKey($clientId)
                ->lockForUpdate()
                ->first();

            if ($client === null || ! $client->isCliente() || ! $client->is_active || blank($client->locker_code)) {
                throw ValidationException::withMessages([
                    'user_id' => 'El cliente seleccionado no es válido, está inactivo o no tiene casillero asignado.',
                ]);
            }

            $prealert = null;

            if ($prealertId !== null) {
                $prealert = Prealert::query()
                    ->whereKey($prealertId)
                    ->lockForUpdate()
                    ->first();

                if ($prealert === null) {
                    throw ValidationException::withMessages([
                        'prealert_id' => 'La prealerta seleccionada no existe.',
                    ]);
                }

                if ((int) $prealert->user_id !== (int) $client->getKey()) {
                    throw ValidationException::withMessages([
                        'prealert_id' => 'La prealerta seleccionada no pertenece al cliente indicado.',
                    ]);
                }

                if ($prealert->status !== LogisticsStatus::Prealertado) {
                    throw ValidationException::withMessages([
                        'prealert_id' => 'Solo se pueden vincular prealertas que continúen en estado Prealertado.',
                    ]);
                }

                $alreadyLinked = Package::query()
                    ->where('prealert_id', $prealert->getKey())
                    ->whereKeyNot($lockedPackage->getKey())
                    ->exists();

                if ($alreadyLinked) {
                    throw ValidationException::withMessages([
                        'prealert_id' => 'La prealerta seleccionada ya fue vinculada a otro paquete.',
                    ]);
                }
            }

            $now = now();

            $lockedPackage->user_id = $client->getKey();
            $lockedPackage->prealert_id = $prealert?->getKey();
            $lockedPackage->locker_code_received = $lockedPackage->locker_code_received ?? $client->locker_code;
            $lockedPackage->status = LogisticsStatus::EnBodega;
            $lockedPackage->associated_at = $now;

            if ($prealert !== null) {
                $lockedPackage->carrier = $lockedPackage->carrier ?? $prealert->carrier;
                $lockedPackage->description = $lockedPackage->description ?? $prealert->item_description;

                if ((float) $lockedPackage->declared_value_usd <= 0) {
                    $lockedPackage->declared_value_usd = $prealert->declared_value_usd;
                }
            }

            if ($warehouseNotes !== null && trim($warehouseNotes) !== '') {
                $trimmedNotes = trim($warehouseNotes);
                $lockedPackage->warehouse_notes = filled($lockedPackage->warehouse_notes)
                    ? "{$lockedPackage->warehouse_notes}\n{$trimmedNotes}"
                    : $trimmedNotes;
            }

            $lockedPackage->save();

            if ($prealert !== null) {
                $prealert->forceFill([
                    'status' => LogisticsStatus::EnBodega,
                    'matched_at' => $now,
                ])->save();
            }

            ShipmentEvent::query()->create([
                'package_id' => $lockedPackage->getKey(),
                'prealert_id' => $prealert?->getKey(),
                'recorded_by' => $operator->getKey(),
                'status' => LogisticsStatus::EnBodega,
                'tracking_number' => $lockedPackage->tracking_number,
                'carrier' => $lockedPackage->carrier,
                'location' => 'Bodega Miami, FL',
                'description' => $prealert !== null
                    ? sprintf(
                        'Paquete %s asociado manualmente a %s (%s) y vinculado a la prealerta %s.',
                        $lockedPackage->warehouse_code,
                        $client->name,
                        $client->locker_code,
                        $prealert->tracking_number,
                    )
                    : sprintf(
                        'Paquete %s asociado manualmente al casillero de %s (%s).',
                        $lockedPackage->warehouse_code,
                        $client->name,
                        $client->locker_code,
                    ),
                'metadata' => [
                    'source' => 'manual_association',
                    'client_id' => $client->getKey(),
                    'locker_code' => $client->locker_code,
                    'prealert_id' => $prealert?->getKey(),
                ],
                'is_public' => true,
                'occurred_at' => $now,
            ]);

            return $lockedPackage->fresh(['user', 'prealert']) ?? $lockedPackage;
        }, attempts: 5);

        if ($notify) {
            Notification::make()
                ->title('Paquete asociado correctamente')
                ->body(sprintf(
                    '%s ahora pertenece a %s (%s) en estado En Bodega.',
                    $associatedPackage->warehouse_code,
                    $associatedPackage->user?->name ?? 'Cliente',
                    $associatedPackage->user?->locker_code ?? '—',
                ))
                ->icon('heroicon-o-link')
                ->success()
                ->send();
        }

        return $associatedPackage;
    }
}
