<x-filament-panels::page>
    <x-filament::section
        heading="Estado del Entorno y Salud del Servidor"
        description="Diagnóstico en vivo de PHP, Laravel, cachés compiladas y migraciones pendientes."
        icon="heroicon-o-cpu-chip"
    >
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 0.85rem;">
            <div style="padding: 0.75rem 0.9rem; border: 1px solid #e2e8f0; border-radius: 0.65rem; background: #f8fafc;">
                <div style="font-size: 0.75rem; color: #64748b; font-weight: 600;">Entorno / Debug</div>
                <div style="margin-top: 0.35rem; display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                    <x-filament::badge color="primary">{{ strtoupper($diagnostics['environment']) }}</x-filament::badge>
                    <x-filament::badge :color="$diagnostics['debug_enabled'] && $diagnostics['environment'] === 'production' ? 'danger' : ($diagnostics['debug_enabled'] ? 'warning' : 'success')">
                        {{ $diagnostics['debug_enabled'] ? 'DEBUG ON' : 'DEBUG OFF' }}
                    </x-filament::badge>
                </div>
            </div>

            <div style="padding: 0.75rem 0.9rem; border: 1px solid #e2e8f0; border-radius: 0.65rem; background: #f8fafc;">
                <div style="font-size: 0.75rem; color: #64748b; font-weight: 600;">Motor PHP / Laravel</div>
                <div style="margin-top: 0.35rem; font-size: 0.9rem; font-weight: 700; color: #0f172a;">
                    PHP {{ $diagnostics['php_version'] }} · L{{ $diagnostics['laravel_version'] }}
                </div>
            </div>

            <div style="padding: 0.75rem 0.9rem; border: 1px solid #e2e8f0; border-radius: 0.65rem; background: #f8fafc;">
                <div style="font-size: 0.75rem; color: #64748b; font-weight: 600;">Migraciones Pendientes</div>
                <div style="margin-top: 0.35rem;">
                    <x-filament::badge :color="$diagnostics['pending_migrations'] > 0 ? 'warning' : 'success'">
                        {{ $diagnostics['pending_migrations'] > 0 ? $diagnostics['pending_migrations'] . ' pendiente(s)' : 'Al día (0 pendientes)' }}
                    </x-filament::badge>
                </div>
            </div>

            <div style="padding: 0.75rem 0.9rem; border: 1px solid #e2e8f0; border-radius: 0.65rem; background: #f8fafc;">
                <div style="font-size: 0.75rem; color: #64748b; font-weight: 600;">Caché Config / Rutas</div>
                <div style="margin-top: 0.35rem; display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                    <x-filament::badge :color="$diagnostics['config_cached'] ? 'success' : 'gray'">
                        Config: {{ $diagnostics['config_cached'] ? 'Activa' : 'No' }}
                    </x-filament::badge>
                    <x-filament::badge :color="$diagnostics['routes_cached'] ? 'success' : 'gray'">
                        Rutas: {{ $diagnostics['routes_cached'] ? 'Activa' : 'No' }}
                    </x-filament::badge>
                </div>
            </div>

            <div style="padding: 0.75rem 0.9rem; border: 1px solid #e2e8f0; border-radius: 0.65rem; background: #f8fafc;">
                <div style="font-size: 0.75rem; color: #64748b; font-weight: 600;">Enlace public/storage</div>
                <div style="margin-top: 0.35rem;">
                    <x-filament::badge :color="$diagnostics['storage_linked'] ? 'success' : 'warning'">
                        {{ $diagnostics['storage_linked'] ? 'Vinculado' : 'Sin enlazar' }}
                    </x-filament::badge>
                </div>
            </div>
        </div>
    </x-filament::section>

    @if ($lastExecution !== null)
        <x-filament::section
            heading="Salida de Consola"
            icon="heroicon-o-command-line"
        >
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.65rem;">
                <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                    <code style="font-size: 0.82rem; font-weight: 700; color: #1d4ed8; background: #eff6ff; padding: 0.2rem 0.55rem; border-radius: 0.4rem;">
                        {{ $lastExecution['cli'] }}
                    </code>
                    <x-filament::badge :color="$lastExecution['exit_code'] === 0 ? 'success' : 'danger'">
                        Exit {{ $lastExecution['exit_code'] }} · {{ $lastExecution['duration_ms'] }} ms
                    </x-filament::badge>
                    <span style="font-size: 0.78rem; color: #64748b;">
                        {{ $lastExecution['ran_at'] }}
                    </span>
                </div>

                <x-filament::button
                    size="xs"
                    color="gray"
                    wire:click="clearOutput"
                >
                    Limpiar visor
                </x-filament::button>
            </div>

            <pre style="margin: 0; white-space: pre-wrap; word-break: break-word; background: #0f172a; color: #e2e8f0; padding: 1rem 1.15rem; border-radius: 0.75rem; font-size: 0.8rem; line-height: 1.5; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; max-height: 24rem; overflow-y: auto;">{{ $lastExecution['output'] }}</pre>
        </x-filament::section>
    @endif

    @foreach ($catalog as $categoryName => $tasks)
        <x-filament::section
            :heading="$categoryName"
            icon="heroicon-o-play-circle"
        >
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 1rem;">
                @foreach ($tasks as $task)
                    <div style="display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem; padding: 1rem; border: 1px solid #e2e8f0; border-radius: 0.75rem; background: #ffffff;">
                        <div>
                            <div style="font-size: 0.95rem; font-weight: 700; color: #0f172a; margin-bottom: 0.25rem;">
                                {{ $task['title'] }}
                            </div>
                            <code style="display: inline-block; font-size: 0.75rem; color: #334155; background: #f1f5f9; padding: 0.15rem 0.45rem; border-radius: 0.35rem; margin-bottom: 0.5rem;">
                                {{ $task['cli'] }}
                            </code>
                            <p style="margin: 0; font-size: 0.82rem; line-height: 1.45; color: #475569;">
                                {{ $task['description'] }}
                            </p>
                        </div>

                        <div style="display: flex; justify-content: flex-end;">
                            @if ($task['requires_confirmation'])
                                <x-filament::button
                                    size="sm"
                                    :color="$task['color']"
                                    icon="heroicon-o-play"
                                    wire:click="mountAction('confirmAndExecuteTask', { taskKey: '{{ $task['key'] }}', cli: '{{ $task['cli'] }}' })"
                                >
                                    Ejecutar
                                </x-filament::button>
                            @else
                                <x-filament::button
                                    size="sm"
                                    :color="$task['color']"
                                    icon="heroicon-o-play"
                                    wire:click="executeTask('{{ $task['key'] }}')"
                                    wire:loading.attr="disabled"
                                >
                                    Ejecutar
                                </x-filament::button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach

    <x-filament-actions::modals />
</x-filament-panels::page>
