<?php

declare(strict_types=1);

namespace App\Actions\Prealerts;

use App\Enums\Carrier;
use App\Enums\LogisticsStatus;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PrealertAction
{
    /**
     * Punto de entrada unificado para crear o actualizar una prealerta del cliente.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(User $user, array $data, ?Prealert $prealert = null): Prealert
    {
        if ($prealert !== null) {
            return $this->update($prealert, $user, $data);
        }

        return $this->create($user, $data);
    }

    /**
     * Crea una nueva prealerta con estado inicial 'prealertado' y su evento de trazabilidad.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $user, array $data): Prealert
    {
        $validated = $this->validateInput($data);

        return DB::transaction(function () use ($user, $validated): Prealert {
            $this->ensureActiveTrackingIsUnique($validated['tracking_number']);

            $prealert = Prealert::query()->create([
                'user_id' => $user->getKey(),
                'tracking_number' => $validated['tracking_number'],
                'store_name' => $validated['store_name'],
                'carrier' => $validated['carrier'],
                'declared_value_usd' => $validated['declared_value_usd'],
                'wish_to_consolidate' => $validated['wish_to_consolidate'],
                'item_description' => $validated['item_description'],
                'notes' => $validated['notes'],
                'status' => LogisticsStatus::Prealertado,
            ]);

            $consolidationMode = $prealert->wish_to_consolidate
                ? 'solicita consolidación en bodega'
                : 'solicita despacho directo';

            ShipmentEvent::query()->create([
                'prealert_id' => $prealert->getKey(),
                'recorded_by' => $user->getKey(),
                'status' => LogisticsStatus::Prealertado,
                'tracking_number' => $prealert->tracking_number,
                'carrier' => $prealert->carrier,
                'location' => 'Portal Cliente',
                'description' => sprintf(
                    'Prealerta registrada (%s · %s, USD $%s) — %s.',
                    $prealert->store_name,
                    $prealert->carrier,
                    number_format((float) $prealert->declared_value_usd, 2, '.', ','),
                    $consolidationMode,
                ),
                'metadata' => [
                    'action' => 'created',
                    'store_name' => $prealert->store_name,
                    'declared_value_usd' => (float) $prealert->declared_value_usd,
                    'wish_to_consolidate' => $prealert->wish_to_consolidate,
                ],
                'is_public' => true,
                'occurred_at' => now(),
            ]);

            return $prealert;
        }, attempts: 3);
    }

    /**
     * Actualiza una prealerta existente del cliente mientras permanezca en estado 'prealertado'.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(Prealert $prealert, User $actor, array $data): Prealert
    {
        if ((int) $prealert->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('No tienes permiso para modificar esta prealerta.');
        }

        if (! $prealert->isEditableByClient()) {
            throw ValidationException::withMessages([
                'tracking_number' => 'Solo puedes editar prealertas que aún no hayan sido recibidas en bodega.',
            ]);
        }

        $validated = $this->validateInput($data);

        return DB::transaction(function () use ($prealert, $actor, $validated): Prealert {
            $lockedPrealert = Prealert::query()
                ->whereKey($prealert->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedPrealert->user_id !== (int) $actor->getKey()) {
                throw new AuthorizationException('No tienes permiso para modificar esta prealerta.');
            }

            if (! $lockedPrealert->isEditableByClient()) {
                throw ValidationException::withMessages([
                    'tracking_number' => 'Esta prealerta ya fue procesada en bodega y no admite cambios.',
                ]);
            }

            $this->ensureActiveTrackingIsUnique(
                trackingNumber: $validated['tracking_number'],
                ignorePrealertId: (int) $lockedPrealert->getKey(),
            );

            $lockedPrealert->fill([
                'tracking_number' => $validated['tracking_number'],
                'store_name' => $validated['store_name'],
                'carrier' => $validated['carrier'],
                'declared_value_usd' => $validated['declared_value_usd'],
                'wish_to_consolidate' => $validated['wish_to_consolidate'],
                'item_description' => $validated['item_description'],
                'notes' => $validated['notes'],
            ]);

            $dirtyFields = array_keys($lockedPrealert->getDirty());
            $lockedPrealert->save();

            if ($dirtyFields !== []) {
                ShipmentEvent::query()->create([
                    'prealert_id' => $lockedPrealert->getKey(),
                    'recorded_by' => $actor->getKey(),
                    'status' => LogisticsStatus::Prealertado,
                    'tracking_number' => $lockedPrealert->tracking_number,
                    'carrier' => $lockedPrealert->carrier,
                    'location' => 'Portal Cliente',
                    'description' => sprintf(
                        'Datos de prealerta actualizados por el cliente (%s · %s).',
                        $lockedPrealert->store_name,
                        $lockedPrealert->carrier,
                    ),
                    'metadata' => [
                        'action' => 'updated',
                        'updated_fields' => $dirtyFields,
                        'declared_value_usd' => (float) $lockedPrealert->declared_value_usd,
                        'wish_to_consolidate' => $lockedPrealert->wish_to_consolidate,
                    ],
                    'is_public' => true,
                    'occurred_at' => now(),
                ]);
            }

            return $lockedPrealert;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     tracking_number: string,
     *     store_name: string,
     *     carrier: string,
     *     declared_value_usd: float,
     *     wish_to_consolidate: bool,
     *     item_description: ?string,
     *     notes: ?string
     * }
     *
     * @throws ValidationException
     */
    private function validateInput(array $data): array
    {
        $normalized = [
            'tracking_number' => isset($data['tracking_number'])
                ? strtoupper(preg_replace('/\s+/', '', trim((string) $data['tracking_number'])) ?? '')
                : '',
            'store_name' => isset($data['store_name']) ? trim((string) $data['store_name']) : '',
            'carrier' => isset($data['carrier']) ? trim((string) $data['carrier']) : '',
            'declared_value_usd' => $data['declared_value_usd'] ?? null,
            'wish_to_consolidate' => filter_var(
                $data['wish_to_consolidate'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ),
            'item_description' => isset($data['item_description']) && trim((string) $data['item_description']) !== ''
                ? trim((string) $data['item_description'])
                : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null,
        ];

        $validator = Validator::make(
            $normalized,
            [
                'tracking_number' => ['required', 'string', 'min:4', 'max:100', 'regex:/^[A-Z0-9\-_]+$/'],
                'store_name' => ['required', 'string', 'min:2', 'max:120'],
                'carrier' => ['required', 'string', Rule::in(Carrier::values())],
                'declared_value_usd' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
                'wish_to_consolidate' => ['required', 'boolean'],
                'item_description' => ['nullable', 'string', 'max:1000'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            [
                'tracking_number.required' => 'El número de tracking es obligatorio.',
                'tracking_number.min' => 'El número de tracking debe tener al menos 4 caracteres.',
                'tracking_number.regex' => 'El número de tracking solo puede contener letras, números y guiones.',
                'store_name.required' => 'La empresa remitente o tienda es obligatoria.',
                'carrier.required' => 'Debes seleccionar una transportadora.',
                'carrier.in' => 'La transportadora seleccionada no es válida.',
                'declared_value_usd.required' => 'El valor de compra en USD es obligatorio.',
                'declared_value_usd.min' => 'El valor de compra debe ser mayor a $0.00 USD.',
                'wish_to_consolidate.boolean' => 'Debes indicar si deseas consolidar el paquete.',
            ],
        );

        /** @var array{tracking_number: string, store_name: string, carrier: string, declared_value_usd: numeric-string|float|int, wish_to_consolidate: bool, item_description: ?string, notes: ?string} $clean */
        $clean = $validator->validate();

        return [
            'tracking_number' => $clean['tracking_number'],
            'store_name' => $clean['store_name'],
            'carrier' => $clean['carrier'],
            'declared_value_usd' => round((float) $clean['declared_value_usd'], 2),
            'wish_to_consolidate' => (bool) $clean['wish_to_consolidate'],
            'item_description' => $clean['item_description'],
            'notes' => $clean['notes'],
        ];
    }

    /**
     * Garantiza bajo bloqueo pesimista que no exista otra prealerta o paquete activo con el mismo tracking.
     *
     * @throws ValidationException
     */
    private function ensureActiveTrackingIsUnique(string $trackingNumber, ?int $ignorePrealertId = null): void
    {
        $duplicatePrealertExists = Prealert::query()
            ->where('tracking_number', $trackingNumber)
            ->where('status', '!=', LogisticsStatus::Entregado->value)
            ->when(
                $ignorePrealertId !== null,
                static fn (Builder $query): Builder => $query->whereKeyNot($ignorePrealertId),
            )
            ->lockForUpdate()
            ->exists();

        if ($duplicatePrealertExists) {
            throw ValidationException::withMessages([
                'tracking_number' => "El tracking {$trackingNumber} ya está registrado en una prealerta activa.",
            ]);
        }

        $duplicatePackageExists = Package::query()
            ->where(function (Builder $query) use ($trackingNumber): void {
                $query->where('tracking_number', $trackingNumber)
                    ->orWhere('secondary_tracking_number', $trackingNumber);
            })
            ->where('status', '!=', LogisticsStatus::Entregado->value)
            ->when(
                $ignorePrealertId !== null,
                static fn (Builder $query): Builder => $query->where(function (Builder $inner) use ($ignorePrealertId): void {
                    $inner->whereNull('prealert_id')
                        ->orWhere('prealert_id', '!=', $ignorePrealertId);
                }),
            )
            ->lockForUpdate()
            ->exists();

        if ($duplicatePackageExists) {
            throw ValidationException::withMessages([
                'tracking_number' => "El tracking {$trackingNumber} ya corresponde a un paquete activo en bodega.",
            ]);
        }
    }
}
