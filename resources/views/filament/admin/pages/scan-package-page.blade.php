<x-filament-panels::page>
    <div
        x-data="{
            focusScanner() {
                this.$nextTick(() => {
                    if (this.$refs.scanInput) {
                        this.$refs.scanInput.focus();
                        this.$refs.scanInput.select();
                    }
                });
            }
        }"
        x-init="focusScanner()"
        x-on:scan-completed.window="if ($wire.keepContinuousFocus) { focusScanner(); }"
        x-on:keydown.f2.window.prevent="focusScanner()"
        style="display: flex; flex-direction: column; gap: 1.5rem;"
    >
        {{-- Indicadores rápidos de operación en bodega --}}
        <x-filament::grid :default="1" :sm="3" class="gap-4">
            <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider" style="color: #64748b;">
                        Recibidos Hoy
                    </span>
                    <x-filament::icon icon="heroicon-o-inbox-arrow-down" class="h-5 w-5" style="color: #2563eb;" />
                </div>
                <p class="mt-2 text-2xl font-bold" style="color: #0f172a;">
                    {{ $receivedTodayCount }}
                </p>
            </div>

            <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider" style="color: #1d4ed8;">
                        En Bodega (Listos)
                    </span>
                    <x-filament::icon icon="heroicon-o-building-storefront" class="h-5 w-5" style="color: #2563eb;" />
                </div>
                <p class="mt-2 text-2xl font-bold" style="color: #1e3a8a;">
                    {{ $inWarehouseCount }}
                </p>
            </div>

            <a
                href="{{ $unassociatedUrl }}"
                style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 0.75rem; padding: 1rem 1.25rem; display: block; text-decoration: none;"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider" style="color: #b45309;">
                        Por Asociar (Pendientes)
                    </span>
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" style="color: #d97706;" />
                </div>
                <p class="mt-2 text-2xl font-bold" style="color: #78350f;">
                    {{ $unassociatedCount }}
                </p>
            </a>
        </x-filament::grid>

        {{-- Estación de lectura con código de barras / QR --}}
        <x-filament::section
            icon="heroicon-o-qr-code"
            icon-color="primary"
        >
            <x-slot name="heading">
                Estación de Escaneo Rápido · {{ $activeWarehouseLabel }}
            </x-slot>

            <x-slot name="description">
                Coloca el cursor en el campo principal y dispara el lector USB/Bluetooth. La mayoría de lectores envían <strong>Enter</strong> automáticamente; presiona <strong>F2</strong> en cualquier momento para recuperar el foco.
            </x-slot>

            <form wire:submit="processScan" style="display: flex; flex-direction: column; gap: 1.25rem;">
                <div
                    style="background-color: #f8fafc; border: 2px dashed #93c5fd; border-radius: 0.75rem; padding: 1.25rem;"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div style="flex: 1;">
                            <label
                                for="scanner-code-input"
                                class="block text-sm font-semibold"
                                style="color: #0f172a; margin-bottom: 0.5rem;"
                            >
                                Tracking / Código de Barras / QR
                            </label>
                            <input
                                id="scanner-code-input"
                                x-ref="scanInput"
                                wire:model="scannedCode"
                                type="text"
                                autofocus
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                placeholder="Escanea aquí el tracking (ej: 1Z999AA10123456784) y presiona Enter..."
                                class="w-full font-mono text-lg font-semibold focus:outline-none"
                                style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.625rem; padding: 0.75rem 1rem; text-transform: uppercase;"
                            >
                        </div>

                        <div class="flex items-center gap-3">
                            <x-filament::button
                                type="submit"
                                size="lg"
                                color="primary"
                                icon="heroicon-o-bolt"
                                wire:loading.attr="disabled"
                                wire:target="processScan"
                            >
                                <span wire:loading.remove wire:target="processScan">Registrar Escaneo</span>
                                <span wire:loading wire:target="processScan">Procesando...</span>
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs" style="color: #475569;">
                        <label class="inline-flex cursor-pointer items-center gap-2">
                            <input
                                type="checkbox"
                                wire:model.live="keepContinuousFocus"
                                style="border-radius: 0.25rem; border: 1px solid #94a3b8;"
                            >
                            <span>Mantener foco automático continuo tras cada lectura</span>
                        </label>
                        <span>Atajo rápido: <strong>F2</strong> para enfocar lector · <strong>Enter</strong> para procesar</span>
                    </div>
                </div>

                {{-- Datos opcionales de recepción rápida (Grid 3 columnas) --}}
                <x-filament::grid :default="1" :sm="2" :lg="3" class="gap-4">
                    <div>
                        <label
                            for="scanner-carrier"
                            class="block text-xs font-semibold"
                            style="color: #475569; margin-bottom: 0.375rem;"
                        >
                            Transportadora (Opcional)
                        </label>
                        <select
                            id="scanner-carrier"
                            wire:model="carrier"
                            class="w-full text-sm"
                            style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.5rem 0.75rem;"
                        >
                            <option value="">Detectar de prealerta / Sin especificar</option>
                            @foreach ($carrierOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label
                            for="scanner-weight"
                            class="block text-xs font-semibold"
                            style="color: #475569; margin-bottom: 0.375rem;"
                        >
                            Peso Báscula en lb (Opcional)
                        </label>
                        <input
                            id="scanner-weight"
                            wire:model="weightLb"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="Ej: 4.25"
                            class="w-full text-sm"
                            style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.5rem 0.75rem;"
                        >
                    </div>

                    <div>
                        <label
                            for="scanner-locker"
                            class="block text-xs font-semibold"
                            style="color: #475569; margin-bottom: 0.375rem;"
                        >
                            Casillero Impreso en Etiqueta (Opcional)
                        </label>
                        <input
                            id="scanner-locker"
                            wire:model="lockerCodeReceived"
                            type="text"
                            placeholder="Ej: IZP-0001"
                            class="w-full font-mono text-sm"
                            style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.5rem 0.75rem; text-transform: uppercase;"
                        >
                    </div>
                </x-filament::grid>

                <div>
                    <label
                        for="scanner-notes"
                        class="block text-xs font-semibold"
                        style="color: #475569; margin-bottom: 0.375rem;"
                    >
                        Observaciones de Bodega (Opcional)
                    </label>
                    <input
                        id="scanner-notes"
                        wire:model="warehouseNotes"
                        type="text"
                        placeholder="Ej: Caja ligeramente golpeada en esquina superior, contenido intacto"
                        class="w-full text-sm"
                        style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.5rem 0.75rem;"
                    >
                </div>
            </form>
        </x-filament::section>

        {{-- Tarjeta de feedback visual inmediato del último escaneo --}}
        @if ($lastScan !== null)
            @php
                $palette = match ($lastScan['severity'] ?? 'warning') {
                    'success' => ['bg' => '#eff6ff', 'border' => '#93c5fd', 'title' => '#1e40af', 'text' => '#1e3a8a', 'badgeBg' => '#dbeafe', 'badgeText' => '#1d4ed8', 'icon' => 'heroicon-o-check-circle'],
                    'danger' => ['bg' => '#fef2f2', 'border' => '#fca5a5', 'title' => '#991b1b', 'text' => '#7f1d1d', 'badgeBg' => '#fee2e2', 'badgeText' => '#b91c1c', 'icon' => 'heroicon-o-no-symbol'],
                    default => ['bg' => '#fffbeb', 'border' => '#fcd34d', 'title' => '#92400e', 'text' => '#78350f', 'badgeBg' => '#fef3c7', 'badgeText' => '#b45309', 'icon' => 'heroicon-o-exclamation-triangle'],
                };
            @endphp

            <div
                style="background-color: {{ $palette['bg'] }}; border: 1px solid {{ $palette['border'] }}; border-radius: 0.75rem; padding: 1.25rem 1.5rem;"
            >
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-3">
                        <x-filament::icon
                            :icon="$palette['icon']"
                            class="h-7 w-7 shrink-0"
                            style="color: {{ $palette['title'] }};"
                        />
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-xs font-bold uppercase tracking-wider"
                                    style="background-color: {{ $palette['badgeBg'] }}; color: {{ $palette['badgeText'] }}; border-radius: 9999px; padding: 0.15rem 0.625rem;"
                                >
                                    {{ $lastScan['outcome_label'] }}
                                </span>
                                <span class="font-mono text-xs font-semibold" style="color: {{ $palette['text'] }};">
                                    Lectura: {{ $lastScan['scanned_code'] }} · {{ $lastScan['scanned_at'] }}
                                </span>
                            </div>

                            <h3 class="mt-1.5 text-base font-bold" style="color: {{ $palette['title'] }};">
                                {{ $lastScan['title'] }}
                            </h3>
                            <p class="mt-0.5 text-sm" style="color: {{ $palette['text'] }};">
                                {{ $lastScan['message'] }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        @if (! empty($lastScan['package_url']))
                            <x-filament::button
                                tag="a"
                                :href="$lastScan['package_url']"
                                color="gray"
                                size="sm"
                                icon="heroicon-o-eye"
                            >
                                Ver paquete {{ $lastScan['warehouse_code'] ?? '' }}
                            </x-filament::button>
                        @endif

                        @if (($lastScan['outcome'] ?? '') === 'unassociated_created')
                            <x-filament::button
                                tag="a"
                                :href="$unassociatedUrl"
                                color="warning"
                                size="sm"
                                icon="heroicon-o-user-plus"
                            >
                                Asociar ahora
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        {{-- Historial de la sesión actual --}}
        @if ($recentScans !== [])
            <x-filament::section
                icon="heroicon-o-clock"
            >
                <x-slot name="heading">
                    Últimos Escaneos de la Sesión ({{ count($recentScans) }})
                </x-slot>

                <x-slot name="headerEnd">
                    <x-filament::button
                        type="button"
                        color="gray"
                        size="sm"
                        icon="heroicon-o-trash"
                        wire:click="clearRecentScans"
                    >
                        Limpiar historial visual
                    </x-filament::button>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table class="w-full text-left text-sm" style="border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.75rem;">Hora</th>
                                <th style="padding: 0.625rem 0.75rem;">Código Escaneado</th>
                                <th style="padding: 0.625rem 0.75rem;">Bodega</th>
                                <th style="padding: 0.625rem 0.75rem;">Cliente / Casillero</th>
                                <th style="padding: 0.625rem 0.75rem;">Resultado</th>
                                <th style="padding: 0.625rem 0.75rem;">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentScans as $item)
                                @php
                                    $rowBadge = match ($item['severity'] ?? 'warning') {
                                        'success' => ['bg' => '#dbeafe', 'text' => '#1d4ed8'],
                                        'danger' => ['bg' => '#fee2e2', 'text' => '#b91c1c'],
                                        default => ['bg' => '#fef3c7', 'text' => '#b45309'],
                                    };
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td class="font-mono text-xs" style="padding: 0.625rem 0.75rem; color: #64748b;">
                                        {{ $item['scanned_at'] }}
                                    </td>
                                    <td class="font-mono font-semibold" style="padding: 0.625rem 0.75rem; color: #0f172a;">
                                        {{ $item['scanned_code'] }}
                                    </td>
                                    <td class="font-mono" style="padding: 0.625rem 0.75rem; color: #334155;">
                                        {{ $item['warehouse_code'] ?? '—' }}
                                    </td>
                                    <td style="padding: 0.625rem 0.75rem; color: #334155;">
                                        @if (! empty($item['client_name']))
                                            <strong>{{ $item['locker_code'] }}</strong> · {{ $item['client_name'] }}
                                        @elseif (! empty($item['locker_code']))
                                            Etiqueta: <span class="font-mono">{{ $item['locker_code'] }}</span>
                                        @else
                                            <span style="color: #94a3b8;">Sin asignar</span>
                                        @endif
                                    </td>
                                    <td style="padding: 0.625rem 0.75rem;">
                                        <span
                                            class="text-xs font-semibold"
                                            style="background-color: {{ $rowBadge['bg'] }}; color: {{ $rowBadge['text'] }}; border-radius: 9999px; padding: 0.2rem 0.6rem; white-space: nowrap;"
                                        >
                                            {{ $item['outcome_label'] }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.75rem;">
                                        @if (! empty($item['package_url']))
                                            <a
                                                href="{{ $item['package_url'] }}"
                                                class="text-xs font-semibold"
                                                style="color: #2563eb;"
                                            >
                                                Ver detalle
                                            </a>
                                        @else
                                            <span class="text-xs" style="color: #94a3b8;">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
