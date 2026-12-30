<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Actions\Imports\ImportGuidesBatchAction;
use App\Enums\ImportRowStatus;
use App\Filament\Admin\Resources\GuideImportBatchResource;
use App\Models\ClientType;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\Developer\SystemBackupService;
use App\Services\ExternalGuideImportService;
use App\Services\OperationalSettingsService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportExternalGuidesPage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationGroup = 'Guías';

    protected static ?string $navigationLabel = 'Importar Guías (ControlBox)';

    protected static ?string $title = 'Importación Rápida de Guías (ControlBox / Excel)';

    protected static ?string $slug = 'importar-guias';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.admin.pages.import-external-guides-page';

    public mixed $uploadedFile = null;

    public string $originalFilename = '';

    public string $detectedFormat = '';

    public string $defaultRatePerLbUsd = '3.00';

    public string $trmCop = '4200.00';

    public string $filterMode = 'all';

    /**
     * @var list<array<string, mixed>>
     */
    public array $rows = [];

    /**
     * @var list<string>
     */
    public array $parseWarnings = [];

    public function mount(): void
    {
        $this->defaultRatePerLbUsd = number_format(
            (float) config('iziprime.liquidation.default_rate_per_lb_usd', 3.00),
            2,
            '.',
            '',
        );
        $this->trmCop = number_format(
            (float) config('iziprime.liquidation.default_trm_cop', 4200.00),
            2,
            '.',
            '',
        );
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega())
            && app(OperationalSettingsService::class)->controlboxExcelEnabled();
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('download_sample')
                ->label('Descargar ejemplo ControlBox (.xls)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (ExternalGuideImportService $service): StreamedResponse => response()->streamDownload(
                    static function () use ($service): void {
                        echo $service->sampleHtmlXlsContent();
                    },
                    'ejemplo-controlbox.xls',
                    ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8'],
                )),

            Action::make('history')
                ->label('Historial de Lotes')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->url(GuideImportBatchResource::getUrl('index')),
        ];
    }

    public function quickCreateClientAction(): Action
    {
        return Action::make('quickCreateClient')
            ->modalHeading('Crear Cliente Rápido y Asignar Casillero')
            ->modalDescription('Se generará automáticamente su código IZP-XXXX y se vinculará a todas las guías pendientes de este mismo destinatario en el lote actual.')
            ->modalSubmitActionLabel('Crear y asignar')
            ->modalWidth('lg')
            ->fillForm(function (array $arguments): array {
                $idx = (int) ($arguments['index'] ?? -1);
                $row = $this->rows[$idx] ?? [];

                return [
                    'name' => (string) ($row['clean_recipient_name'] ?? $row['external_recipient'] ?? ''),
                    'email' => '',
                    'phone' => (string) ($row['external_phone'] ?? ''),
                    'city_co' => (string) ($row['destination_city_co'] ?? ''),
                    'address_co' => '',
                    'client_type_id' => ClientType::resolveDefault()?->getKey(),
                ];
            })
            ->form([
                Forms\Components\Grid::make(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nombre Completo')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Ej: Oscar Canchica'),

                        Forms\Components\TextInput::make('email')
                            ->label('Correo Electrónico')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(User::class, 'email')
                            ->validationAttribute('correo electrónico')
                            ->validationMessages([
                                'unique' => 'Correo electrónico ya registrado',
                            ])
                            ->placeholder('cliente@correo.com'),

                        Forms\Components\TextInput::make('phone')
                            ->label('Teléfono / WhatsApp')
                            ->tel()
                            ->required()
                            ->maxLength(30)
                            ->validationAttribute('teléfono')
                            ->placeholder('3001234567'),

                        Forms\Components\TextInput::make('city_co')
                            ->label('Ciudad Destino (Colombia)')
                            ->maxLength(120)
                            ->placeholder('Bogotá D.C., Medellín, Cali...'),

                        Forms\Components\TextInput::make('address_co')
                            ->label('Dirección en Colombia')
                            ->required()
                            ->maxLength(255)
                            ->validationAttribute('dirección en Colombia')
                            ->columnSpanFull()
                            ->placeholder('Calle 100 # 15-20 Apto 402'),

                        Forms\Components\Select::make('client_type_id')
                            ->label('Tipo de Cliente (Bodega EE. UU.)')
                            ->required()
                            ->native(false)
                            ->columnSpanFull()
                            ->options(static fn (): array => ClientType::query()
                                ->with('warehouse')
                                ->active()
                                ->orderByDesc('is_default')
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(static function (ClientType $type): array {
                                    $wh = $type->warehouse !== null
                                        ? "{$type->warehouse->code} · {$type->warehouse->city}"
                                        : 'Bodega principal';

                                    return [$type->getKey() => "{$type->name} ({$wh})"];
                                })
                                ->all()),
                    ]),
            ])
            ->action(function (array $data, array $arguments, ExternalGuideImportService $importService): void {
                $idx = (int) ($arguments['index'] ?? -1);
                $client = $importService->createQuickClient($data);

                if (isset($this->rows[$idx])) {
                    $result = $importService->assignClientAndPropagate(
                        rows: $this->rows,
                        sourceIndex: $idx,
                        clientId: (int) $client->getKey(),
                        trmCop: max(1.0, (float) $this->trmCop),
                    );
                    $this->rows = $result['rows'];
                    $totalAssigned = 1 + $result['propagated_count'];

                    Notification::make()
                        ->title("Cliente {$client->locker_code} · {$client->name} creado")
                        ->body("Asignado automáticamente a {$totalAssigned} guía(s) del lote.")
                        ->success()
                        ->send();
                }
            });
    }

    public function updatedUploadedFile(ExternalGuideImportService $importService): void
    {
        if (! $this->uploadedFile instanceof TemporaryUploadedFile) {
            return;
        }

        $clientOriginalName = $this->uploadedFile->getClientOriginalName();
        $extension = strtolower(pathinfo($clientOriginalName, PATHINFO_EXTENSION));

        if (! in_array($extension, ['xls', 'xlsx', 'csv', 'txt', 'html', 'htm'], true)) {
            Notification::make()
                ->title('Formato no soportado')
                ->body('Carga un archivo .xls exportado desde ControlBox (HTML o Excel), .xlsx o .csv.')
                ->danger()
                ->send();

            $this->reset('uploadedFile');

            return;
        }

        try {
            $preview = $importService->parseFile(
                filePath: $this->uploadedFile->getRealPath(),
                originalFilename: $clientOriginalName,
                defaultRatePerLbUsd: max(0.0, (float) $this->defaultRatePerLbUsd),
                trmCop: max(1.0, (float) $this->trmCop),
            );
        } catch (ValidationException $exception) {
            $firstMessage = collect($exception->errors())->flatten()->first()
                ?? 'No fue posible leer el archivo seleccionado.';

            Notification::make()
                ->title('Error al analizar archivo')
                ->body((string) $firstMessage)
                ->danger()
                ->send();

            $this->reset('uploadedFile');

            return;
        }

        $this->originalFilename = $preview->originalFilename;
        $this->detectedFormat = $preview->detectedFormat;
        $this->rows = $preview->rows;
        $this->parseWarnings = $preview->warnings;
        $this->filterMode = 'all';

        $attentionCount = count(array_filter(
            $this->rows,
            static fn (array $r): bool => ($r['status'] ?? '') !== ImportRowStatus::Ready->value,
        ));

        Notification::make()
            ->title('Archivo procesado correctamente')
            ->body(sprintf(
                'Se leyeron %d guía(s) desde %s.%s',
                count($this->rows),
                $this->originalFilename,
                $attentionCount > 0 ? " {$attentionCount} fila(s) requieren revisión o son duplicados." : ' Todas listas para importar.',
            ))
            ->color($attentionCount > 0 ? 'warning' : 'success')
            ->icon('heroicon-o-document-check')
            ->send();
    }

    public function handleClientChange(int $index, ExternalGuideImportService $importService): void
    {
        if (! isset($this->rows[$index])) {
            return;
        }

        $rawClientId = $this->rows[$index]['client_id'] ?? null;
        $clientId = ($rawClientId === '' || $rawClientId === 0 || $rawClientId === '0' || $rawClientId === null)
            ? null
            : (int) $rawClientId;

        $result = $importService->assignClientAndPropagate(
            rows: $this->rows,
            sourceIndex: $index,
            clientId: $clientId,
            trmCop: max(1.0, (float) $this->trmCop),
        );

        $this->rows = $result['rows'];

        if ($result['propagated_count'] > 0) {
            $extra = $result['propagated_count'];
            Notification::make()
                ->title("Cliente aplicado también a otras {$extra} guía(s) del mismo destinatario")
                ->info()
                ->duration(3500)
                ->send();
        }
    }

    public function refreshRow(int $index, ExternalGuideImportService $importService): void
    {
        if (! isset($this->rows[$index])) {
            return;
        }

        $this->rows[$index] = $importService->recalculateRow(
            $this->rows[$index],
            max(1.0, (float) $this->trmCop),
        );
    }

    public function confirmSuggestedClient(int $index, ExternalGuideImportService $importService): void
    {
        if (! isset($this->rows[$index]) || empty($this->rows[$index]['client_id'])) {
            return;
        }

        $result = $importService->assignClientAndPropagate(
            rows: $this->rows,
            sourceIndex: $index,
            clientId: (int) $this->rows[$index]['client_id'],
            trmCop: max(1.0, (float) $this->trmCop),
        );

        $this->rows = $result['rows'];
    }

    public function confirmAllSuggestedClients(ExternalGuideImportService $importService): void
    {
        $trm = max(1.0, (float) $this->trmCop);
        $confirmed = 0;

        foreach ($this->rows as $idx => $row) {
            if (! empty($row['client_id']) && empty($row['client_confirmed']) && empty($row['duplicate_in_db']) && empty($row['duplicate_in_file'])) {
                $row['client_confirmed'] = true;
                $this->rows[$idx] = $importService->recalculateRow($row, $trm);
                $confirmed++;
            }
        }

        Notification::make()
            ->title("Se confirmaron {$confirmed} sugerencia(s) de cliente")
            ->success()
            ->send();
    }

    public function excludeIncompleteRows(): void
    {
        $excluded = 0;

        foreach ($this->rows as $idx => $row) {
            if (! empty($row['include']) && ($row['status'] ?? '') !== ImportRowStatus::Ready->value) {
                $this->rows[$idx]['include'] = false;
                $excluded++;
            }
        }

        Notification::make()
            ->title("Se desmarcaron {$excluded} fila(s) con novedades")
            ->info()
            ->send();
    }

    public function recalculateAllWithGlobalTrm(ExternalGuideImportService $importService): void
    {
        $trm = max(1.0, (float) $this->trmCop);

        foreach ($this->rows as $idx => $row) {
            $this->rows[$idx] = $importService->recalculateRow($row, $trm);
        }
    }

    public function applyDefaultRateToAll(ExternalGuideImportService $importService): void
    {
        $rate = number_format(max(0.0, (float) $this->defaultRatePerLbUsd), 2, '.', '');
        $trm = max(1.0, (float) $this->trmCop);

        foreach ($this->rows as $idx => $row) {
            $row['rate_per_lb_usd'] = $rate;
            $this->rows[$idx] = $importService->recalculateRow($row, $trm);
        }

        Notification::make()
            ->title("Tarifa USD \${$rate}/lb aplicada a todo el lote")
            ->info()
            ->send();
    }

    public function resetBatch(): void
    {
        $this->reset([
            'uploadedFile',
            'originalFilename',
            'detectedFormat',
            'rows',
            'parseWarnings',
            'filterMode',
        ]);
    }

    public function confirmImport(ImportGuidesBatchAction $importAction): void
    {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            Notification::make()
                ->title('Sesión no válida')
                ->danger()
                ->send();

            return;
        }

        try {
            $warehouseId = app(ActiveWarehouseService::class)->resolveForReception()?->getKey();

            $batch = $importAction->execute(
                rows: $this->rows,
                operator: $operator,
                originalFilename: $this->originalFilename !== '' ? $this->originalFilename : 'lote-controlbox.xls',
                detectedFormat: $this->detectedFormat !== '' ? $this->detectedFormat : 'manual',
                defaultRatePerLbUsd: max(0.0, (float) $this->defaultRatePerLbUsd),
                trmCop: max(1.0, (float) $this->trmCop),
                warehouseId: $warehouseId,
                notify: true,
            );

            if ($this->uploadedFile instanceof TemporaryUploadedFile && is_string($this->uploadedFile->getRealPath())) {
                app(SystemBackupService::class)->archiveImportedSpreadsheet(
                    sourcePath: $this->uploadedFile->getRealPath(),
                    batchCode: $batch->code,
                    originalFilename: $batch->original_filename,
                );
            }

            $this->redirect(GuideImportBatchResource::getUrl('view', ['record' => $batch]));
        } catch (ValidationException $exception) {
            $firstError = collect($exception->errors())->flatten()->first()
                ?? 'Revisa las filas marcadas en ámbar o rojo antes de confirmar.';

            Notification::make()
                ->title('Revisión pendiente en el lote')
                ->body((string) $firstError)
                ->icon('heroicon-o-exclamation-triangle')
                ->danger()
                ->persistent()
                ->send();
        } catch (AuthorizationException $exception) {
            Notification::make()
                ->title('Operación no autorizada')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $clients = User::query()
            ->clientes()
            ->active()
            ->orderByRaw('locker_code IS NULL, locker_code ASC')
            ->orderBy('name')
            ->get(['id', 'name', 'locker_code']);

        $totalRows = count($this->rows);
        $readyCount = 0;
        $attentionCount = 0;
        $suggestedCount = 0;
        $duplicateCount = 0;
        $selectedCount = 0;
        $selectedClientIds = [];
        $selectedBoxes = 0;
        $selectedWeight = 0.0;
        $selectedUsd = 0.0;
        $selectedCop = 0;

        foreach ($this->rows as $row) {
            $status = (string) ($row['status'] ?? '');
            $isDuplicate = ! empty($row['duplicate_in_db']) || ! empty($row['duplicate_in_file']);

            if ($isDuplicate) {
                $duplicateCount++;
            } elseif ($status === ImportRowStatus::Ready->value) {
                $readyCount++;
            } else {
                $attentionCount++;
                if ($status === ImportRowStatus::NeedsClientConfirmation->value) {
                    $suggestedCount++;
                }
            }

            if (! empty($row['include']) && ! $isDuplicate) {
                $selectedCount++;
                if (! empty($row['client_id'])) {
                    $selectedClientIds[(int) $row['client_id']] = true;
                }
                $selectedBoxes += (int) ($row['boxes_count'] ?? 1);
                $selectedWeight += (float) ($row['weight_lb'] ?? 0);
                $selectedUsd += (float) ($row['total_usd'] ?? 0);
                $selectedCop += (int) ($row['total_cop'] ?? 0);
            }
        }

        return [
            'clientOptions' => $clients,
            'activeWarehouseLabel' => app(ActiveWarehouseService::class)->resolveForReception()?->locationLabel() ?? 'Bodega Principal',
            'metrics' => [
                'total_rows' => $totalRows,
                'ready_count' => $readyCount,
                'attention_count' => $attentionCount,
                'suggested_count' => $suggestedCount,
                'duplicate_count' => $duplicateCount,
                'selected_count' => $selectedCount,
                'selected_clients_count' => count($selectedClientIds),
                'selected_boxes' => $selectedBoxes,
                'selected_weight' => round($selectedWeight, 2),
                'selected_usd' => round($selectedUsd, 2),
                'selected_cop' => $selectedCop,
            ],
        ];
    }
}
