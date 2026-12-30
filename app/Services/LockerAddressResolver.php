<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClientType;
use App\Models\User;
use App\Models\Warehouse;

final class LockerAddressResolver
{
    /**
     * Resuelve la dirección física completa en EE. UU. desde la bodega asociada al tipo de cliente.
     *
     * @return array{
     *     clientTypeName: string,
     *     clientTypeCode: string,
     *     warehouseName: string,
     *     lockerCode: string,
     *     recipientLine: string,
     *     street: string,
     *     addressLine2: string,
     *     city: string,
     *     state: string,
     *     zipCode: string,
     *     country: string,
     *     phone: string,
     *     receivingHours: string,
     *     fullAddressText: string
     * }
     */
    public function resolveForUser(?User $user): array
    {
        $lockerCode = $user !== null && filled($user->locker_code)
            ? (string) $user->locker_code
            : 'PENDIENTE';

        $clientName = $user !== null ? trim($user->name) : 'Cliente IZIPrime';

        $clientType = $this->resolveClientType($user);
        $warehouse = $this->resolveWarehouse($clientType);

        $clientTypeName = $clientType?->name ?? 'Estándar';
        $clientTypeCode = $clientType?->code ?? 'estandar';

        $warehouseName = $warehouse?->name
            ?? $clientType?->warehouse_name
            ?? (string) config('iziprime.us_locker.warehouse_name', 'IZIPrime Logistics Miami');
        $street = $warehouse?->street
            ?? $clientType?->street
            ?? (string) config('iziprime.us_locker.street', '8450 NW 70th St');
        $suitePrefix = $warehouse?->suite_prefix
            ?? $clientType?->suite_prefix
            ?? (string) config('iziprime.us_locker.suite_prefix', 'Suite 102');
        $city = $warehouse?->city
            ?? $clientType?->city
            ?? (string) config('iziprime.us_locker.city', 'Miami');
        $state = $warehouse?->state
            ?? $clientType?->state
            ?? (string) config('iziprime.us_locker.state', 'FL');
        $zipCode = $warehouse?->zip_code
            ?? $clientType?->zip_code
            ?? (string) config('iziprime.us_locker.zip_code', '33166');
        $country = $warehouse?->country
            ?? $clientType?->country
            ?? (string) config('iziprime.us_locker.country', 'Estados Unidos');
        $phone = $warehouse?->phone
            ?? $clientType?->phone
            ?? (string) config('iziprime.us_locker.phone', '+1 (305) 555-0199');
        $receivingHours = $warehouse?->receiving_hours
            ?? $clientType?->receiving_hours
            ?? (string) config('iziprime.us_locker.receiving_hours', 'Lunes a Viernes · 9:00 AM – 5:30 PM EST');

        $recipientLine = "{$clientName} ({$lockerCode})";
        $addressLine2 = filled($suitePrefix)
            ? "{$suitePrefix} · Casillero {$lockerCode}"
            : "Casillero {$lockerCode}";

        $fullAddressText = implode("\n", [
            "Nombre del destinatario: {$recipientLine}",
            "Dirección (Línea 1): {$street}",
            "Suite y casillero (Línea 2): {$addressLine2}",
            "Ciudad: {$city}",
            "Estado: {$state}",
            "Código postal (ZIP): {$zipCode}",
            "País: {$country}",
            "Teléfono: {$phone}",
        ]);

        return [
            'clientTypeName' => $clientTypeName,
            'clientTypeCode' => $clientTypeCode,
            'warehouseName' => $warehouseName,
            'lockerCode' => $lockerCode,
            'recipientLine' => $recipientLine,
            'street' => $street,
            'addressLine2' => $addressLine2,
            'city' => $city,
            'state' => $state,
            'zipCode' => $zipCode,
            'country' => $country,
            'phone' => $phone,
            'receivingHours' => $receivingHours,
            'fullAddressText' => $fullAddressText,
        ];
    }

    private function resolveClientType(?User $user): ?ClientType
    {
        if ($user !== null && $user->client_type_id !== null) {
            $assigned = $user->relationLoaded('clientType')
                ? $user->clientType
                : $user->clientType()->with('warehouse')->first();

            if ($assigned instanceof ClientType && $assigned->is_active) {
                return $assigned;
            }
        }

        return ClientType::query()
            ->with('warehouse')
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }

    private function resolveWarehouse(?ClientType $clientType): ?Warehouse
    {
        if ($clientType !== null && $clientType->warehouse_id !== null) {
            $assignedWarehouse = $clientType->relationLoaded('warehouse')
                ? $clientType->warehouse
                : $clientType->warehouse()->first();

            if ($assignedWarehouse instanceof Warehouse && $assignedWarehouse->is_active) {
                return $assignedWarehouse;
            }
        }

        return Warehouse::resolveDefault();
    }
}
