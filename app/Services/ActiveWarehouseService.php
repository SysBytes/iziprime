<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Collection;

final class ActiveWarehouseService
{
    public const string SESSION_KEY = 'iziprime.active_warehouse_id';

    public function activeId(): ?int
    {
        if (! session()->has(self::SESSION_KEY)) {
            $default = Warehouse::resolveDefault();

            return $default?->getKey();
        }

        $value = session()->get(self::SESSION_KEY);

        if ($value === 'all' || $value === null) {
            return null;
        }

        $id = (int) $value;
        $exists = Warehouse::query()->active()->whereKey($id)->exists();

        if (! $exists) {
            $default = Warehouse::resolveDefault();
            session()->put(self::SESSION_KEY, $default?->getKey() ?? 'all');

            return $default?->getKey();
        }

        return $id;
    }

    public function active(): ?Warehouse
    {
        $id = $this->activeId();

        if ($id === null) {
            return null;
        }

        return Warehouse::query()->active()->find($id);
    }

    public function resolveForReception(): ?Warehouse
    {
        return $this->active() ?? Warehouse::resolveDefault();
    }

    public function setActive(?int $warehouseId): void
    {
        if ($warehouseId === null) {
            session()->put(self::SESSION_KEY, 'all');

            return;
        }

        $warehouse = Warehouse::query()->active()->findOrFail($warehouseId);
        session()->put(self::SESSION_KEY, $warehouse->getKey());
    }

    /**
     * @return Collection<int, Warehouse>
     */
    public function activeWarehouses(): Collection
    {
        return Warehouse::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();
    }
}
