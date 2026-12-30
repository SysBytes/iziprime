<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class CreateDeveloperUserAction
{
    /**
     * Crea el único super usuario con rol Developer dentro de una transacción segura.
     *
     * @param  array{name: string, email: string, password: string}  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data): User
    {
        $normalized = [
            'name' => trim((string) ($data['name'] ?? '')),
            'email' => Str::lower(trim((string) ($data['email'] ?? ''))),
            'password' => (string) ($data['password'] ?? ''),
        ];

        Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)],
        ], [
            'email.unique' => 'Correo electrónico ya registrado.',
        ])->validate();

        return DB::transaction(static function () use ($normalized): User {
            $existing = User::query()
                ->where('role', UserRole::Developer->value)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof User) {
                throw ValidationException::withMessages([
                    'role' => "Ya existe un usuario con rol Developer ({$existing->email}). Solo puede existir 1 usuario Developer en el sistema.",
                ]);
            }

            return User::query()->create([
                'name' => $normalized['name'],
                'email' => $normalized['email'],
                'password' => $normalized['password'],
                'role' => UserRole::Developer,
                'client_type_id' => null,
                'locker_code' => null,
                'is_active' => true,
            ]);
        }, attempts: 5);
    }
}
