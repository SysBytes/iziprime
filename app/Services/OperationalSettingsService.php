<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class OperationalSettingsService
{
    public const string CACHE_KEY = 'iziprime.operational_settings';

    /**
     * @var array<string, bool|string>
     */
    public const array DEFAULTS = [
        'enable_coming_soon' => false,
        'coming_soon_launch_date' => '',
        'enable_warehouse_scanner' => false,
        'enable_own_guides' => false,
        'enable_controlbox_excel' => true,
        'enable_controlbox_api' => false,
        'controlbox_api_url' => '',
    ];

    /**
     * @return array<string, bool|string>
     */
    public function all(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 300, static function (): array {
                if (! Schema::hasTable('system_settings')) {
                    return self::DEFAULTS;
                }

                $stored = SystemSetting::query()
                    ->whereIn('key', array_keys(self::DEFAULTS))
                    ->pluck('value', 'key')
                    ->all();

                $resolved = self::DEFAULTS;

                foreach (self::DEFAULTS as $key => $default) {
                    if (! array_key_exists($key, $stored)) {
                        continue;
                    }

                    $raw = $stored[$key];
                    $resolved[$key] = is_bool($default)
                        ? filter_var($raw, FILTER_VALIDATE_BOOLEAN)
                        : (string) ($raw ?? '');
                }

                return $resolved;
            });
        } catch (Throwable) {
            return self::DEFAULTS;
        }
    }

    public function comingSoonEnabled(): bool
    {
        return (bool) ($this->all()['enable_coming_soon'] ?? false);
    }

    public function comingSoonLaunchDate(): string
    {
        return (string) ($this->all()['coming_soon_launch_date'] ?? '');
    }

    public function warehouseScannerEnabled(): bool
    {
        return (bool) ($this->all()['enable_warehouse_scanner'] ?? false);
    }

    public function ownGuidesEnabled(): bool
    {
        return (bool) ($this->all()['enable_own_guides'] ?? false);
    }

    public function controlboxExcelEnabled(): bool
    {
        return (bool) ($this->all()['enable_controlbox_excel'] ?? true);
    }

    public function controlboxApiEnabled(): bool
    {
        return (bool) ($this->all()['enable_controlbox_api'] ?? false);
    }

    public function controlboxApiUrl(): string
    {
        return (string) ($this->all()['controlbox_api_url'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws AuthorizationException
     */
    public function update(array $values, User $operator): void
    {
        if (! $operator->is_active || ! $operator->isAdmin()) {
            throw new AuthorizationException('Solo administradores activos pueden modificar la configuración operativa.');
        }

        DB::transaction(static function () use ($values, $operator): void {
            foreach (self::DEFAULTS as $key => $default) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $normalized = is_bool($default)
                    ? ((bool) $values[$key] ? '1' : '0')
                    : trim((string) ($values[$key] ?? ''));

                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $normalized,
                        'updated_by' => $operator->getKey(),
                    ],
                );
            }
        });

        $this->clearCache();
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
