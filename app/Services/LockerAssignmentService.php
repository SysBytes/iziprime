<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class LockerAssignmentService
{
    public const string PREFIX = 'IZP';
    public const int PAD_LENGTH = 4;

    private const string MYSQL_LOCK_NAME = 'iziprime_locker_code_sequence';
    private const int LOCK_TIMEOUT_SECONDS = 10;

    /**
     * Asigna de forma atomica un locker_code unico (ej. IZP-0001) a un usuario con rol cliente.
     */
    public function assignToUser(User $user): string
    {
        if (! $user->exists) {
            throw new InvalidArgumentException('El usuario debe existir en base de datos antes de asignar un casillero.');
        }

        if ($user->role !== UserRole::Cliente) {
            throw new InvalidArgumentException('Solo los usuarios con rol cliente pueden tener codigo de casillero.');
        }

        return DB::transaction(function () use ($user): string {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->role !== UserRole::Cliente) {
                throw new InvalidArgumentException('Solo los usuarios con rol cliente pueden tener codigo de casillero.');
            }

            if (is_string($lockedUser->locker_code) && $lockedUser->locker_code !== '') {
                $this->syncLockerCodeOnInstance($user, $lockedUser->locker_code);

                return $lockedUser->locker_code;
            }

            $code = $this->withSequenceLock(function (): string {
                $code = $this->computeNextAvailableCode();

                if (User::query()->where('locker_code', $code)->exists()) {
                    throw new RuntimeException("El codigo de casillero {$code} ya se encuentra asignado.");
                }

                return $code;
            });

            $lockedUser->forceFill(['locker_code' => $code])->saveQuietly();
            $this->syncLockerCodeOnInstance($user, $code);

            return $code;
        }, attempts: 5);
    }

    /**
     * Genera el siguiente codigo de casillero disponible dentro de una transaccion segura.
     */
    public function generateNextCode(): string
    {
        return DB::transaction(
            fn (): string => $this->withSequenceLock(fn (): string => $this->computeNextAvailableCode()),
            attempts: 5
        );
    }

    /**
     * Valida el formato canonico de un codigo de casillero (ej. IZP-0001).
     */
    public function isValidFormat(string $code): bool
    {
        $pattern = sprintf('/^%s-\d{%d,}$/', preg_quote(self::PREFIX, '/'), self::PAD_LENGTH);

        return preg_match($pattern, $code) === 1;
    }

    /**
     * Ejecuta una operacion de secuencia bajo lock nombrado en MySQL para evitar colisiones concurrentes.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withSequenceLock(callable $callback): mixed
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            return $callback();
        }

        $acquired = $connection->selectOne(
            'SELECT GET_LOCK(?, ?) AS lock_acquired',
            [self::MYSQL_LOCK_NAME, self::LOCK_TIMEOUT_SECONDS]
        );

        if ((int) ($acquired->lock_acquired ?? 0) !== 1) {
            throw new RuntimeException('No fue posible adquirir el bloqueo secuencial para generar el codigo de casillero.');
        }

        try {
            return $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS lock_released', [self::MYSQL_LOCK_NAME]);
        }
    }

    private function computeNextAvailableCode(): string
    {
        $prefixPattern = self::PREFIX . '-%';

        $latestCode = User::query()
            ->whereNotNull('locker_code')
            ->where('locker_code', 'like', $prefixPattern)
            ->orderByRaw('LENGTH(locker_code) DESC')
            ->orderByDesc('locker_code')
            ->lockForUpdate()
            ->value('locker_code');

        $nextNumber = 1;

        if (is_string($latestCode)) {
            $pattern = sprintf('/^%s-(\d+)$/', preg_quote(self::PREFIX, '/'));

            if (preg_match($pattern, $latestCode, $matches) === 1) {
                $nextNumber = ((int) $matches[1]) + 1;
            }
        }

        return sprintf('%s-%0' . self::PAD_LENGTH . 'd', self::PREFIX, $nextNumber);
    }

    private function syncLockerCodeOnInstance(User $user, string $code): void
    {
        $user->setAttribute('locker_code', $code);
        $user->syncOriginalAttribute('locker_code');
    }
}
