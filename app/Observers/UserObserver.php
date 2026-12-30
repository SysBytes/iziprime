<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\UserRole;
use App\Models\ClientType;
use App\Models\User;
use App\Services\LockerAssignmentService;
use InvalidArgumentException;

final class UserObserver
{
    public function __construct(
        private readonly LockerAssignmentService $lockerAssignmentService,
    ) {}

    public function creating(User $user): void
    {
        if ($user->role === null) {
            $user->role = UserRole::Cliente;
        }

        if ($user->is_active === null) {
            $user->is_active = true;
        }

        if ($user->role === UserRole::Developer) {
            $developerExists = User::query()
                ->where('role', UserRole::Developer->value)
                ->lockForUpdate()
                ->exists();

            if ($developerExists) {
                throw new InvalidArgumentException('Solo puede existir un único usuario con rol Developer en el sistema.');
            }
        }

        if ($user->role === UserRole::Cliente && $user->client_type_id === null) {
            $user->client_type_id = ClientType::resolveDefault()?->getKey();
        }

        if ($user->client_type_id !== null) {
            $this->validateClientType($user);
        }

        if (filled($user->locker_code)) {
            $this->validateAndNormalizeLockerCode($user);
        }
    }

    public function created(User $user): void
    {
        if ($user->role === UserRole::Cliente && blank($user->locker_code)) {
            $this->lockerAssignmentService->assignToUser($user);
        }
    }

    public function updating(User $user): void
    {
        if ($user->isDirty('role')) {
            $originalRole = $user->getOriginal('role');
            $originalValue = $originalRole instanceof UserRole ? $originalRole->value : (string) $originalRole;

            if ($originalValue === UserRole::Developer->value && $user->role !== UserRole::Developer) {
                throw new InvalidArgumentException('No se puede cambiar el rol del único usuario Developer del sistema.');
            }

            if ($user->role === UserRole::Developer) {
                $anotherDeveloperExists = User::query()
                    ->where('role', UserRole::Developer->value)
                    ->whereKeyNot($user->getKey())
                    ->lockForUpdate()
                    ->exists();

                if ($anotherDeveloperExists) {
                    throw new InvalidArgumentException('Solo puede existir un único usuario con rol Developer en el sistema.');
                }
            }
        }

        if ($user->isDirty('role') && $user->role !== UserRole::Cliente && filled($user->locker_code)) {
            throw new InvalidArgumentException('Un usuario que no tiene rol cliente no puede conservar un codigo de casillero.');
        }

        if ($user->isDirty('role') && $user->role !== UserRole::Cliente && $user->client_type_id !== null) {
            $user->client_type_id = null;
        }

        if ($user->isDirty('client_type_id') && $user->client_type_id !== null) {
            $this->validateClientType($user);
        }

        if ($user->isDirty('locker_code') && filled($user->locker_code)) {
            $this->validateAndNormalizeLockerCode($user);
        }
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('role') && $user->role === UserRole::Cliente && blank($user->locker_code)) {
            $this->lockerAssignmentService->assignToUser($user);
        }
    }

    private function validateClientType(User $user): void
    {
        if ($user->role !== UserRole::Cliente) {
            throw new InvalidArgumentException('Solo los usuarios con rol cliente pueden tener un tipo de cliente asignado.');
        }

        $isValidActiveType = ClientType::query()
            ->active()
            ->whereKey($user->client_type_id)
            ->exists();

        if (! $isValidActiveType) {
            throw new InvalidArgumentException('El tipo de cliente seleccionado no existe o está inactivo.');
        }
    }

    private function validateAndNormalizeLockerCode(User $user): void
    {
        if ($user->role !== UserRole::Cliente) {
            throw new InvalidArgumentException('Solo los usuarios con rol cliente pueden tener codigo de casillero.');
        }

        $normalized = strtoupper(trim((string) $user->locker_code));

        if (! $this->lockerAssignmentService->isValidFormat($normalized)) {
            throw new InvalidArgumentException("El formato del codigo de casillero '{$normalized}' es invalido.");
        }

        $user->locker_code = $normalized;
    }
}
