<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\User;
use App\Services\ActiveWarehouseService;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class WarehouseSwitcher extends Component
{
    public string $selectedWarehouse = 'all';

    public function mount(ActiveWarehouseService $warehouseService): void
    {
        $activeId = $warehouseService->activeId();
        $this->selectedWarehouse = $activeId !== null ? (string) $activeId : 'all';
    }

    public function updatedSelectedWarehouse(string $value, ActiveWarehouseService $warehouseService): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->is_active || (! $user->isAdmin() && ! $user->isBodega())) {
            return;
        }

        $warehouseId = $value === 'all' ? null : (int) $value;
        $warehouseService->setActive($warehouseId);

        $active = $warehouseService->active();
        $label = $active !== null ? $active->shortLabel() : 'Todas las bodegas';

        Notification::make()
            ->title('Bodega activa actualizada')
            ->body("Mostrando operación de: {$label}.")
            ->icon('heroicon-o-building-storefront')
            ->info()
            ->send();

        $this->redirect(request()->header('Referer') ?: url('/backoffice'), navigate: false);
    }

    public function render(ActiveWarehouseService $warehouseService): View
    {
        return view('livewire.admin.warehouse-switcher', [
            'warehouses' => $warehouseService->activeWarehouses(),
        ]);
    }
}
