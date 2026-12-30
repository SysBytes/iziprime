<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        {{-- Parámetros base del lote y zona de carga rápida --}}
        <x-filament::section
            icon="heroicon-o-arrow-up-tray"
            icon-color="primary"
        >
            <x-slot name="heading">
                Carga de Archivo ControlBox / Excel · {{ $activeWarehouseLabel }}
            </x-slot>

            <x-slot name="description">
                Compatible directamente con el archivo <strong>.xls exportado por ControlBox</strong> (tabla HTML con <code>nrogui</code>, <code>fec_recibo</code>, <code>peso_real</code>, <code>nropaq</code>, <code>rem_nombre</code>, <code>des_nombre</code>, <code>des_telefono</code>), su conversión a <strong>.xlsx</strong> en Excel y archivos <strong>.csv</strong>.
            </x-slot>

            <x-filament::grid :default="1" :sm="2" :lg="4" class="gap-4">
                <div style="grid-column: span 2 / span 2;">
                    <label
                        for="guide-file-input"
                        class="block text-xs font-semibold uppercase tracking-wider"
                        style="color: #475569; margin-bottom: 0.375rem;"
                    >
                        Archivo ControlBox / Excel (.xls, .xlsx, .csv)
                    </label>
                    <input
                        id="guide-file-input"
                        type="file"
                        wire:model="uploadedFile"
                        accept=".xls,.xlsx,.csv,.txt,.html,.htm"
                        class="w-full text-sm"
                        style="background-color: #f8fafc; color: #0f172a; border: 2px dashed #93c5fd; border-radius: 0.625rem; padding: 0.625rem 0.875rem; cursor: pointer;"
                    >
                    <div wire:loading wire:target="uploadedFile" class="mt-1.5 text-xs font-semibold" style="color: #2563eb;">
                        Analizando exportación, detectando clientes, tarifas y duplicados...
                    </div>
                </div>

                <div>
                    <label
                        for="batch-rate-usd"
                        class="block text-xs font-semibold uppercase tracking-wider"
                        style="color: #475569; margin-bottom: 0.375rem;"
                    >
                        Tarifa Base / lb (USD)
                    </label>
                    <div style="display: flex; gap: 0.375rem;">
                        <input
                            id="batch-rate-usd"
                            type="number"
                            step="0.01"
                            min="0"
                            wire:model.live.debounce.250ms="defaultRatePerLbUsd"
                            class="w-full font-mono text-sm font-semibold"
                            style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.55rem 0.75rem;"
                        >
                        @if ($rows !== [])
                            <x-filament::button
                                type="button"
                                color="gray"
                                size="sm"
                                wire:click="applyDefaultRateToAll"
                                title="Sobrescribir tarifa por libra en todas las filas"
                            >
                                Aplicar
                            </x-filament::button>
                        @endif
                    </div>
                </div>

                <div>
                    <label
                        for="batch-trm-cop"
                        class="block text-xs font-semibold uppercase tracking-wider"
                        style="color: #475569; margin-bottom: 0.375rem;"
                    >
                        TRM del Lote (COP)
                    </label>
                    <input
                        id="batch-trm-cop"
                        type="number"
                        step="1"
                        min="1"
                        wire:model.blur="trmCop"
                        wire:change="recalculateAllWithGlobalTrm"
                        class="w-full font-mono text-sm font-semibold"
                        style="background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.55rem 0.75rem;"
                    >
                </div>
            </x-filament::grid>

            @if ($parseWarnings !== [])
                <div style="margin-top: 1rem; background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 0.625rem; padding: 0.75rem 1rem;">
                    @foreach ($parseWarnings as $warning)
                        <p class="text-xs font-medium" style="color: #92400e;">• {{ $warning }}</p>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        @if ($rows !== [])
            {{-- Resumen visual del lote y filtros rápidos --}}
            <x-filament::grid :default="1" :sm="2" :lg="4" class="gap-4">
                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.875rem 1.125rem;">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: #64748b;">
                        Archivo · {{ strtoupper($detectedFormat) }}
                    </p>
                    <p class="mt-1 truncate text-sm font-bold" style="color: #0f172a;" title="{{ $originalFilename }}">
                        {{ $originalFilename }}
                    </p>
                    <p class="mt-0.5 text-xs" style="color: #475569;">
                        {{ $metrics['total_rows'] }} guía(s) detectadas · <strong>{{ $metrics['ready_count'] }} listas</strong>
                    </p>
                </div>

                <div style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 0.75rem; padding: 0.875rem 1.125rem;">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: #b45309;">
                        Requieren Atención
                    </p>
                    <p class="mt-1 text-2xl font-bold" style="color: #78350f;">
                        {{ $metrics['attention_count'] }}
                    </p>
                    <p class="text-xs" style="color: #92400e;">
                        Cliente sin vincular/confirmar o peso faltante
                    </p>
                </div>

                <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 0.75rem; padding: 0.875rem 1.125rem;">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: #b91c1c;">
                        Duplicadas Bloqueadas
                    </p>
                    <p class="mt-1 text-2xl font-bold" style="color: #7f1d1d;">
                        {{ $metrics['duplicate_count'] }}
                    </p>
                    <p class="text-xs" style="color: #991b1b;">
                        Omitidas automáticamente
                    </p>
                </div>

                <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.75rem; padding: 0.875rem 1.125rem;">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: #1d4ed8;">
                        Total Seleccionado ({{ $metrics['selected_count'] }} guías · {{ $metrics['selected_boxes'] }} cajas)
                    </p>
                    <p class="mt-1 text-lg font-bold" style="color: #1e3a8a;">
                        USD ${{ number_format($metrics['selected_usd'], 2, '.', ',') }} · COP ${{ number_format($metrics['selected_cop'], 0, ',', '.') }}
                    </p>
                    <p class="text-xs" style="color: #1e40af;">
                        Peso total: {{ number_format($metrics['selected_weight'], 2, '.', ',') }} lb
                    </p>
                </div>
            </x-filament::grid>

            {{-- Mesa de revisión y edición en línea --}}
            <x-filament::section icon="heroicon-o-table-cells">
                <x-slot name="heading">
                    Revisión y Edición en Línea Antes de Confirmar
                </x-slot>

                <x-slot name="headerEnd">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button
                            type="button"
                            size="xs"
                            :color="$filterMode === 'all' ? 'primary' : 'gray'"
                            wire:click="$set('filterMode', 'all')"
                        >
                            Todas ({{ $metrics['total_rows'] }})
                        </x-filament::button>

                        <x-filament::button
                            type="button"
                            size="xs"
                            :color="$filterMode === 'attention' ? 'warning' : 'gray'"
                            wire:click="$set('filterMode', 'attention')"
                        >
                            Atención ({{ $metrics['attention_count'] }})
                        </x-filament::button>

                        <x-filament::button
                            type="button"
                            size="xs"
                            :color="$filterMode === 'duplicates' ? 'danger' : 'gray'"
                            wire:click="$set('filterMode', 'duplicates')"
                        >
                            Duplicadas ({{ $metrics['duplicate_count'] }})
                        </x-filament::button>

                        @if ($metrics['suggested_count'] > 0)
                            <x-filament::button
                                type="button"
                                size="xs"
                                color="warning"
                                icon="heroicon-o-check"
                                wire:click="confirmAllSuggestedClients"
                            >
                                Confirmar sugeridos ({{ $metrics['suggested_count'] }})
                            </x-filament::button>
                        @endif

                        @if ($metrics['attention_count'] > 0)
                            <x-filament::button
                                type="button"
                                size="xs"
                                color="gray"
                                wire:click="excludeIncompleteRows"
                            >
                                Omitir pendientes
                            </x-filament::button>
                        @endif

                        <x-filament::button
                            type="button"
                            size="xs"
                            color="gray"
                            icon="heroicon-o-x-mark"
                            wire:click="resetBatch"
                        >
                            Limpiar
                        </x-filament::button>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table class="w-full text-left text-xs" style="border-collapse: collapse; min-width: 1000px;">
                        <thead>
                            <tr style="border-bottom: 2px solid #e2e8f0; color: #475569; background-color: #f8fafc;">
                                <th style="padding: 0.6rem 0.5rem; width: 2.25rem;">Inc.</th>
                                <th style="padding: 0.6rem 0.5rem;">Estado</th>
                                <th style="padding: 0.6rem 0.5rem;">Guía / Remitente</th>
                                <th style="padding: 0.6rem 0.5rem; min-width: 250px;">Cliente / Casillero</th>
                                <th style="padding: 0.6rem 0.4rem; width: 4.25rem;">Cajas</th>
                                <th style="padding: 0.6rem 0.4rem; width: 5.5rem;">Peso (lb)</th>
                                <th style="padding: 0.6rem 0.4rem; width: 5.5rem;">Tarifa $</th>
                                <th style="padding: 0.6rem 0.4rem; width: 5.25rem;">Seguro $</th>
                                <th style="padding: 0.6rem 0.4rem; width: 5.25rem;">Reemp. $</th>
                                <th style="padding: 0.6rem 0.4rem; width: 5.25rem;">Reexp. $</th>
                                <th style="padding: 0.6rem 0.5rem; text-align: right;">Total USD / COP</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $idx => $row)
                                @php
                                    $isDup = ! empty($row['duplicate_in_db']) || ! empty($row['duplicate_in_file']);
                                    $isReady = ($row['status'] ?? '') === 'ready';

                                    if ($filterMode === 'attention' && ($isReady || $isDup)) {
                                        continue;
                                    }
                                    if ($filterMode === 'duplicates' && ! $isDup) {
                                        continue;
                                    }

                                    $rowStyle = match ($row['severity'] ?? 'success') {
                                        'danger' => 'background-color: #fef2f2; border-left: 4px solid #ef4444;',
                                        'warning' => 'background-color: #fffbeb; border-left: 4px solid #f59e0b;',
                                        default => 'background-color: #ffffff; border-left: 4px solid #10b981;',
                                    };

                                    $badgeStyle = match ($row['severity'] ?? 'success') {
                                        'danger' => 'background-color: #fee2e2; color: #b91c1c;',
                                        'warning' => 'background-color: #fef3c7; color: #b45309;',
                                        default => 'background-color: #dcfce7; color: #15803d;',
                                    };
                                @endphp

                                <tr
                                    wire:key="guide-import-row-{{ $idx }}"
                                    style="{{ $rowStyle }} border-bottom: 1px solid #e2e8f0;"
                                >
                                    <td style="padding: 0.55rem 0.5rem; vertical-align: top;">
                                        <input
                                            type="checkbox"
                                            wire:model.live="rows.{{ $idx }}.include"
                                            @disabled($isDup)
                                            style="border-radius: 0.25rem; cursor: pointer;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.5rem; vertical-align: top;">
                                        <span
                                            class="font-semibold"
                                            style="{{ $badgeStyle }} display: inline-block; border-radius: 9999px; padding: 0.15rem 0.55rem; white-space: nowrap;"
                                        >
                                            {{ $row['status_label'] }}
                                        </span>
                                        @if (! empty($row['attention_note']))
                                            <p style="margin-top: 0.25rem; color: #64748b; max-width: 170px; line-height: 1.25;">
                                                {{ $row['attention_note'] }}
                                            </p>
                                        @endif
                                    </td>

                                    <td style="padding: 0.55rem 0.5rem; vertical-align: top;">
                                        <input
                                            type="text"
                                            wire:model.blur="rows.{{ $idx }}.tracking_number"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono font-bold"
                                            style="width: 100%; min-width: 145px; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.45rem; text-transform: uppercase;"
                                        >
                                        <div style="margin-top: 0.25rem; color: #64748b; line-height: 1.3;">
                                            {{ $row['received_at'] }}
                                            @if (! empty($row['sender_name']))
                                                · <strong>{{ $row['sender_name'] }}</strong>
                                            @endif
                                            @if (! empty($row['destination_city_co']))
                                                <span style="background-color: #e0f2fe; color: #0369a1; border-radius: 0.25rem; padding: 0.05rem 0.35rem; font-weight: 600; margin-left: 0.2rem;">
                                                    {{ $row['destination_city_co'] }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    <td style="padding: 0.55rem 0.5rem; vertical-align: top;">
                                        <div style="display: flex; gap: 0.25rem; align-items: center;">
                                            <select
                                                wire:model="rows.{{ $idx }}.client_id"
                                                wire:change="handleClientChange({{ $idx }})"
                                                @disabled($isDup)
                                                style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.3rem 0.45rem;"
                                            >
                                                <option value="">— Seleccionar cliente —</option>
                                                @foreach ($clientOptions as $client)
                                                    <option value="{{ $client->id }}">
                                                        {{ $client->locker_code ? $client->locker_code . ' · ' : '' }}{{ $client->name }}
                                                    </option>
                                                @endforeach
                                            </select>

                                            @if (! empty($row['client_id']) && empty($row['client_confirmed']) && ! $isDup)
                                                <button
                                                    type="button"
                                                    wire:click="confirmSuggestedClient({{ $idx }})"
                                                    title="Confirmar cliente sugerido (también aplica a otras guías del mismo destinatario)"
                                                    style="background-color: #f59e0b; color: #ffffff; border: none; border-radius: 0.375rem; padding: 0.3rem 0.5rem; font-weight: 700; cursor: pointer; flex-shrink: 0;"
                                                >
                                                    ✓
                                                </button>
                                            @endif

                                            @if (empty($row['client_id']) && ! $isDup)
                                                <button
                                                    type="button"
                                                    wire:click="mountAction('quickCreateClient', { index: {{ $idx }} })"
                                                    title="Crear cliente nuevo con estos datos y asignar casillero IZP-XXXX"
                                                    style="background-color: #2563eb; color: #ffffff; border: none; border-radius: 0.375rem; padding: 0.3rem 0.55rem; font-weight: 700; cursor: pointer; flex-shrink: 0;"
                                                >
                                                    +
                                                </button>
                                            @endif
                                        </div>

                                        @if (! empty($row['external_recipient']) || ! empty($row['external_phone']) || ! empty($row['external_locker']))
                                            <p style="margin-top: 0.25rem; color: #64748b; line-height: 1.2;">
                                                ControlBox: <strong>{{ $row['external_recipient'] ?: '—' }}</strong>
                                                @if (! empty($row['external_locker']))
                                                    [{{ $row['external_locker'] }}]
                                                @endif
                                                @if (! empty($row['external_phone']))
                                                    · Tel: {{ $row['external_phone'] }}
                                                @endif
                                            </p>
                                        @endif
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="1"
                                            step="1"
                                            wire:model.blur="rows.{{ $idx }}.boxes_count"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            wire:model.blur="rows.{{ $idx }}.weight_lb"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono font-semibold"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            wire:model.blur="rows.{{ $idx }}.rate_per_lb_usd"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            wire:model.blur="rows.{{ $idx }}.insurance_usd"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            wire:model.blur="rows.{{ $idx }}.repack_usd"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.4rem; vertical-align: top;">
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            wire:model.blur="rows.{{ $idx }}.reshipping_usd"
                                            wire:change="refreshRow({{ $idx }})"
                                            @disabled($isDup)
                                            class="font-mono"
                                            style="width: 100%; background-color: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 0.375rem; padding: 0.25rem 0.4rem;"
                                        >
                                    </td>

                                    <td style="padding: 0.55rem 0.5rem; vertical-align: top; text-align: right; white-space: nowrap;">
                                        <div class="font-mono font-bold" style="color: #0f172a; font-size: 0.8125rem;">
                                            USD ${{ $row['total_usd'] }}
                                        </div>
                                        <div class="font-mono" style="color: #1d4ed8;">
                                            COP ${{ number_format((int) $row['total_cop'], 0, ',', '.') }}
                                        </div>
                                        <div style="color: #64748b; font-size: 0.6875rem;">
                                            Flete: ${{ $row['freight_usd'] }}
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Barra inferior de confirmación atómica --}}
                <div
                    class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;"
                >
                    <div class="text-sm" style="color: #334155;">
                        Se importarán <strong>{{ $metrics['selected_count'] }} guía(s)</strong>
                        en <strong>{{ $metrics['selected_clients_count'] }} factura(s) de cliente</strong>
                        ({{ $metrics['selected_boxes'] }} cajas · {{ number_format($metrics['selected_weight'], 2, '.', ',') }} lb)
                        por <strong>USD ${{ number_format($metrics['selected_usd'], 2, '.', ',') }}</strong> /
                        <strong>COP ${{ number_format($metrics['selected_cop'], 0, ',', '.') }}</strong>
                        con TRM congelada de <strong>${{ number_format((float) $trmCop, 2, ',', '.') }} COP</strong>.
                    </div>

                    <x-filament::button
                        type="button"
                        size="lg"
                        color="primary"
                        icon="heroicon-o-check-badge"
                        wire:click="confirmImport"
                        wire:loading.attr="disabled"
                        wire:target="confirmImport"
                        :disabled="$metrics['selected_count'] === 0"
                    >
                        <span wire:loading.remove wire:target="confirmImport">
                            Confirmar e Importar Lote ({{ $metrics['selected_count'] }})
                        </span>
                        <span wire:loading wire:target="confirmImport">
                            Guardando lote en transacción...
                        </span>
                    </x-filament::button>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
