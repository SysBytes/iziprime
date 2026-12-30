<x-filament-panels::page>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
        <x-filament::section>
            <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                <span style="font-size: 0.78rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;">
                    Base de Datos ({{ $metrics['db_name'] }})
                </span>
                <span style="font-size: 1.45rem; font-weight: 700; color: #0f172a;">
                    {{ $metrics['db_size_human'] }}
                </span>
                <span style="font-size: 0.82rem; color: #475569;">
                    {{ $metrics['db_tables_count'] }} tablas activas en MySQL
                </span>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                <span style="font-size: 0.78rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;">
                    Archivos Cargados al Sistema
                </span>
                <span style="font-size: 1.45rem; font-weight: 700; color: #0f172a;">
                    {{ $metrics['files_count'] }} archivo(s)
                </span>
                <span style="font-size: 0.82rem; color: #475569;">
                    {{ $metrics['files_size_human'] }} en storage/app (public + private)
                </span>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                <span style="font-size: 0.78rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;">
                    Respaldos Almacenados
                </span>
                <span style="font-size: 1.45rem; font-weight: 700; color: #1d4ed8;">
                    {{ $metrics['backups_count'] }} ZIP(s)
                </span>
                <span style="font-size: 0.82rem; color: #475569;">
                    {{ $metrics['backups_size_human'] }} en carpeta privada segura
                </span>
            </div>
        </x-filament::section>
    </div>

    <x-filament::section
        heading="Historial de Respaldos Disponibles"
        description="Descarga copias locales de seguridad o restaura la base de datos y los archivos cargados en un paso."
        icon="heroicon-o-archive-box"
    >
        @if (count($backups) === 0)
            <div style="padding: 2.25rem 1rem; text-align: center; color: #64748b;">
                <p style="margin: 0 0 0.35rem; font-size: 0.95rem; font-weight: 600; color: #0f172a;">
                    Aún no hay respaldos generados
                </p>
                <p style="margin: 0; font-size: 0.85rem;">
                    Haz clic en <strong>Crear Respaldo Ahora</strong> en la esquina superior derecha para generar tu primer ZIP completo.
                </p>
            </div>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid #e2e8f0; text-align: left; color: #475569;">
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600;">Archivo / Nota</th>
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600;">Tipo</th>
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600;">Contenido</th>
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600;">Tamaño</th>
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600;">Creado</th>
                            <th style="padding: 0.75rem 0.65rem; font-weight: 600; text-align: right;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($backups as $backup)
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 0.8rem 0.65rem;">
                                    <div style="font-weight: 700; color: #0f172a; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.82rem;">
                                        {{ $backup['filename'] }}
                                    </div>
                                    @if ($backup['note'] !== null)
                                        <div style="font-size: 0.78rem; color: #64748b; margin-top: 0.15rem;">
                                            {{ $backup['note'] }}
                                        </div>
                                    @endif
                                </td>

                                <td style="padding: 0.8rem 0.65rem;">
                                    <x-filament::badge :color="$backup['type'] === 'full' ? 'primary' : ($backup['type'] === 'database' ? 'indigo' : 'info')">
                                        {{ $backup['type_label'] }}
                                    </x-filament::badge>
                                </td>

                                <td style="padding: 0.8rem 0.65rem; color: #334155; font-size: 0.82rem;">
                                    @if ($backup['has_database'])
                                        <span>{{ $backup['tables_count'] }} tablas</span>
                                    @endif
                                    @if ($backup['has_database'] && $backup['has_files'])
                                        <span> · </span>
                                    @endif
                                    @if ($backup['has_files'])
                                        <span>{{ $backup['files_count'] }} archivo(s)</span>
                                    @endif
                                </td>

                                <td style="padding: 0.8rem 0.65rem; font-weight: 600; color: #0f172a;">
                                    {{ $backup['size_human'] }}
                                </td>

                                <td style="padding: 0.8rem 0.65rem; color: #475569; font-size: 0.82rem;">
                                    {{ $backup['created_at'] }}
                                </td>

                                <td style="padding: 0.8rem 0.65rem; text-align: right;">
                                    <div style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                        <x-filament::button
                                            size="xs"
                                            color="gray"
                                            icon="heroicon-o-arrow-down-tray"
                                            wire:click="downloadBackup('{{ $backup['filename'] }}')"
                                        >
                                            Descargar
                                        </x-filament::button>

                                        <x-filament::button
                                            size="xs"
                                            color="warning"
                                            icon="heroicon-o-arrow-path"
                                            wire:click="mountAction('restoreBackup', { filename: '{{ $backup['filename'] }}' })"
                                        >
                                            Restaurar
                                        </x-filament::button>

                                        <x-filament::button
                                            size="xs"
                                            color="danger"
                                            icon="heroicon-o-trash"
                                            wire:click="mountAction('deleteBackup', { filename: '{{ $backup['filename'] }}' })"
                                        >
                                            Eliminar
                                        </x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
