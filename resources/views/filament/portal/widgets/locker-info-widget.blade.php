<x-filament-widgets::widget>
    <x-filament::section
        icon="heroicon-o-map-pin"
        icon-color="primary"
    >
        <x-slot name="heading">
            Tu Casillero Internacional en EE. UU. · {{ $warehouseName }}
        </x-slot>

        <x-slot name="description">
            Usa exactamente estos datos como dirección de envío al comprar en Amazon, eBay, Walmart o cualquier tienda de Estados Unidos. Incluye siempre tu código <strong>{{ $lockerCode }}</strong>.
        </x-slot>

        <div
            x-data="{
                lockerCode: @js($lockerCode),
                fullAddressText: @js($fullAddressText),
                copyToClipboard(text, callback) {
                    const fallbackCopy = () => {
                        const textarea = document.createElement('textarea');
                        textarea.value = text;
                        textarea.style.position = 'fixed';
                        textarea.style.opacity = '0';
                        document.body.appendChild(textarea);
                        textarea.focus();
                        textarea.select();
                        document.execCommand('copy');
                        document.body.removeChild(textarea);
                        callback();
                    };

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text)
                            .then(() => callback())
                            .catch(() => fallbackCopy());
                        return;
                    }

                    fallbackCopy();
                }
            }"
            style="display: flex; flex-direction: column; gap: 1.5rem;"
        >
            {{-- Cabecera con Código de Casillero destacado y acciones rápidas --}}
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                style="background-color: #eef2ff; border: 1px solid #c7d2fe; border-radius: 0.75rem; padding: 1.25rem 1.5rem;"
            >
                <div class="flex items-center gap-4">
                    <div
                        class="flex shrink-0 items-center justify-center shadow-sm"
                        style="width: 3rem; height: 3rem; border-radius: 0.75rem; background-color: #4f46e5; color: #ffffff;"
                    >
                        <x-filament::icon
                            icon="heroicon-o-identification"
                            class="h-6 w-6"
                        />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2" style="margin-bottom: 0.125rem;">
                            <p
                                class="text-xs font-semibold uppercase tracking-wider"
                                style="color: #4338ca;"
                            >
                                Tu Código Único de Casillero
                            </p>
                            <span
                                class="text-xs font-semibold"
                                style="background-color: #ffffff; color: #3730a3; border: 1px solid #c7d2fe; border-radius: 9999px; padding: 0.125rem 0.625rem;"
                            >
                                Cliente {{ $clientTypeName }}
                            </span>
                        </div>
                        <p
                            class="font-mono text-2xl font-bold tracking-tight"
                            style="color: #0f172a;"
                        >
                            {{ $lockerCode }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::button
                        color="primary"
                        icon="heroicon-o-clipboard-document"
                        type="button"
                        x-on:click="copyToClipboard(lockerCode, () => $wire.notifyLockerCopied())"
                    >
                        Copiar código
                    </x-filament::button>

                    <x-filament::button
                        color="gray"
                        icon="heroicon-o-clipboard-document-list"
                        type="button"
                        x-on:click="copyToClipboard(fullAddressText, () => $wire.notifyAddressCopied())"
                    >
                        Copiar dirección completa
                    </x-filament::button>

                    <x-filament::button
                        color="success"
                        icon="heroicon-o-bell-alert"
                        tag="a"
                        :href="$createPrealertUrl"
                    >
                        Prealertar compra
                    </x-filament::button>
                </div>
            </div>

            {{-- Grilla responsiva nativa de Filament (3 columnas en escritorio, 2 en tablet, 1 en móvil) --}}
            <x-filament::grid
                :default="1"
                :sm="2"
                :lg="3"
                class="gap-4"
            >
                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-user" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Nombre del destinatario</span>
                    </div>
                    <p class="mt-1.5 text-sm font-semibold" style="color: #0f172a;">{{ $recipientLine }}</p>
                </div>

                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-building-office-2" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Dirección (Línea 1)</span>
                    </div>
                    <p class="mt-1.5 text-sm font-semibold" style="color: #0f172a;">{{ $street }}</p>
                </div>

                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-hashtag" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Suite y casillero (Línea 2)</span>
                    </div>
                    <p class="mt-1.5 text-sm font-semibold" style="color: #4338ca;">{{ $addressLine2 }}</p>
                </div>

                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-globe-americas" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Ciudad, estado y país</span>
                    </div>
                    <p class="mt-1.5 text-sm font-semibold" style="color: #0f172a;">{{ $city }}, {{ $state }} · {{ $country }}</p>
                </div>

                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-inbox" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Código postal (ZIP)</span>
                    </div>
                    <p class="mt-1.5 font-mono text-sm font-semibold" style="color: #0f172a;">{{ $zipCode }}</p>
                </div>

                <div style="background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div class="flex items-center gap-2 text-xs font-medium" style="color: #64748b;">
                        <x-filament::icon icon="heroicon-o-phone" class="h-4 w-4" style="color: #4f46e5;" />
                        <span>Teléfono y horario de bodega</span>
                    </div>
                    <p class="mt-1.5 text-sm font-semibold" style="color: #0f172a;">{{ $phone }}</p>
                    <p class="mt-0.5 text-xs" style="color: #64748b;">{{ $receivingHours }}</p>
                </div>
            </x-filament::grid>

            @if (! $hasColombiaAddress)
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 0.75rem; padding: 0.875rem 1.25rem;"
                >
                    <div class="flex items-start gap-3 sm:items-center">
                        <x-filament::icon
                            icon="heroicon-o-exclamation-triangle"
                            class="h-5 w-5 shrink-0"
                            style="color: #d97706;"
                        />
                        <div class="text-sm" style="color: #92400e;">
                            <strong>Completa tu dirección de entrega en Colombia y teléfono.</strong>
                            Necesitamos estos datos en tu perfil para poder despachar tus envíos cuando lleguen al país.
                        </div>
                    </div>

                    <x-filament::button
                        color="warning"
                        icon="heroicon-o-user-circle"
                        tag="a"
                        :href="$profileUrl"
                        class="shrink-0"
                    >
                        Completar dirección en Colombia
                    </x-filament::button>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
