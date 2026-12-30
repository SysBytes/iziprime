<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        <div style="margin-top: 1.25rem; display: flex; justify-content: flex-end;">
            <x-filament::button
                type="submit"
                icon="heroicon-o-check-circle"
            >
                Guardar Configuración
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
