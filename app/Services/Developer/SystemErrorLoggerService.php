<?php

declare(strict_types=1);

namespace App\Services\Developer;

use App\Models\SystemErrorLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class SystemErrorLoggerService
{
    private const array REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        '_token',
        'api_key',
        'secret',
        'authorization',
        'cookie',
    ];

    private static bool $isCapturing = false;

    /**
     * Registra automáticamente cualquier excepción de servidor (HTTP 500+) evitando recursión.
     */
    public function capture(Throwable $exception, ?Request $request = null): ?SystemErrorLog
    {
        if (self::$isCapturing || ! $this->shouldCapture($exception)) {
            return null;
        }

        self::$isCapturing = true;

        try {
            if (! Schema::hasTable('system_error_logs')) {
                return null;
            }

            $statusCode = $this->resolveStatusCode($exception);
            $userId = null;

            try {
                $authId = auth()->id();
                $userId = is_numeric($authId) ? (int) $authId : null;
            } catch (Throwable) {
                $userId = null;
            }

            $context = [
                'environment' => app()->environment(),
                'php_version' => PHP_VERSION,
                'running_in_console' => app()->runningInConsole(),
            ];

            if ($request instanceof Request) {
                $context['route'] = $request->route()?->getName();
                $context['is_livewire'] = $request->hasHeader('X-Livewire');
                $context['query'] = $this->sanitizePayload($request->query());
                $context['input'] = $this->sanitizePayload($request->except(['_token']));
            }

            return SystemErrorLog::query()->create([
                'status_code' => $statusCode,
                'exception_class' => Str::limit($exception::class, 255, ''),
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : $exception::class,
                'file' => Str::limit($exception->getFile(), 500, ''),
                'line' => $exception->getLine(),
                'trace' => Str::limit($exception->getTraceAsString(), 60000, "\n...[truncado]"),
                'method' => $request !== null ? Str::limit($request->method(), 16, '') : 'CLI',
                'url' => $request !== null ? Str::limit($request->fullUrl(), 1000, '') : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
                'user_id' => $userId,
                'context' => $context,
                'is_resolved' => false,
                'occurred_at' => now(),
            ]);
        } catch (Throwable) {
            return null;
        } finally {
            self::$isCapturing = false;
        }
    }

    public function shouldCapture(Throwable $exception): bool
    {
        if (
            $exception instanceof ValidationException
            || $exception instanceof AuthenticationException
            || $exception instanceof AuthorizationException
            || $exception instanceof TokenMismatchException
            || $exception instanceof ModelNotFoundException
        ) {
            return false;
        }

        return $this->resolveStatusCode($exception) >= 500;
    }

    public function resolveStatusCode(Throwable $exception): int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }

        return 500;
    }

    /**
     * @param  list<int|string>  $ids
     *
     * @throws AuthorizationException
     */
    public function setResolvedState(array $ids, User $developer, bool $resolved = true): int
    {
        $this->authorizeDeveloper($developer);

        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($cleanIds === []) {
            return 0;
        }

        return SystemErrorLog::query()
            ->whereIn('id', $cleanIds)
            ->update([
                'is_resolved' => $resolved,
                'resolved_at' => $resolved ? now() : null,
            ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function purgeResolved(User $developer): int
    {
        $this->authorizeDeveloper($developer);

        return SystemErrorLog::query()->where('is_resolved', true)->delete();
    }

    /**
     * @throws AuthorizationException
     */
    public function purgeAll(User $developer): int
    {
        $this->authorizeDeveloper($developer);

        return SystemErrorLog::query()->delete();
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeDeveloper(User $user): void
    {
        if (! $user->is_active || ! $user->isDeveloper()) {
            throw new AuthorizationException('Esta sección es exclusiva para el super usuario Developer.');
        }
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sanitizePayload(array $data, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['[profundidad máxima]'];
        }

        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::REDACTED_KEYS, true) || str_contains($normalizedKey, 'password') || str_contains($normalizedKey, 'secret')) {
                $sanitized[$key] = '[REDACTADO]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizePayload($value, $depth + 1);
            } elseif (is_string($value)) {
                $sanitized[$key] = Str::limit($value, 500, '...');
            } elseif (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = '[' . get_debug_type($value) . ']';
            }
        }

        return $sanitized;
    }
}
