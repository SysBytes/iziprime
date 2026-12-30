<div style="display: inline-flex; align-items: center; gap: 0.375rem; margin-right: 0.25rem;">
    <span
        style="display: inline-flex; align-items: center; gap: 0.375rem; background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.25rem 0.5rem;"
        title="Cambiar bodega activa"
    >
        <x-filament::icon
            icon="heroicon-o-building-storefront"
            class="h-4 w-4 shrink-0"
            style="color: #2563eb;"
        />

        <select
            wire:model.live="selectedWarehouse"
            aria-label="Seleccionar bodega activa"
            style="background: transparent; border: none; font-size: 0.8125rem; font-weight: 600; color: #0f172a; padding: 0.125rem 1.25rem 0.125rem 0.125rem; cursor: pointer; outline: none;"
        >
            <option value="all">Todas las bodegas</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}">
                    {{ $warehouse->shortLabel() }}
                </option>
            @endforeach
        </select>
    </span>
</div>
