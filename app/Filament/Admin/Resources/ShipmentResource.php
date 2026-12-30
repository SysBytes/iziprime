<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\ConsolidationStatus;
use App\Enums\LiquidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Admin\Pages\ImportExternalGuidesPage;
use App\Filament\Admin\Resources\ShipmentResource\Pages;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\Consolidation;
use App\Models\Package;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use App\Services\ShipmentTrackingService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static ?string $slug = 'shipments';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationGroup = 'Guías';

    protected static ?string $navigationLabel = 'Guías y Seguimiento';

    protected static ?string $modelLabel = 'Guía';

    protected static ?string $pluralModelLabel = 'Guías y Seguimiento';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'tracking_number';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega());
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess()
            && app(OperationalSettingsService::class)->ownGuidesEnabled();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();
        $count = Shipment::query()
            ->forWarehouse($warehouseId)
            ->inTransit()
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function getEloquentQuery(): Builder
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return parent::getEloquentQuery()
            ->with(['user', 'consolidation.packages', 'package', 'liquidation', 'createdBy'])
            ->forWarehouse($warehouseId);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->with(['user', 'consolidation']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'tracking_number',
            'secondary_tracking_number',
            'code',
            'consolidation.code',
            'user.locker_code',
            'user.name',
            'destination_city_co',
        ];
    }

    /**
     * @param  Shipment  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        $locker = $record->user?->locker_code ?? '—';
        $client = $record->user?->name ?? '—';

        return [
            'Despacho' => $record->code,
            'Cliente' => "{$locker} · {$client}",
            'Destino' => (string) ($record->destination_city_co ?? 'Colombia'),
            'Estado' => AdminStatusBadge::shipmentLabel($record->status),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Consolidación o Paquete Liquidado a Despachar')
                    ->description('Selecciona la consolidación liquidada (o paquete individual liquidado) que saldrá hacia Colombia.')
                    ->icon('heroicon-o-squares-plus')
                    ->visible(static fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Select::make('consolidation_id')
                                    ->label('Consolidación Liquidada')
                                    ->native(false)
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->prefixIcon('heroicon-o-squares-plus')
                                    ->placeholder('Selecciona consolidación lista para despacho')
                                    ->helperText('Solo se listan consolidaciones con factura emitida que aún no han sido despachadas.')
                                    ->options(static fn (): array => static::availableConsolidationOptions())
                                    ->requiredWithout('package_id')
                                    ->afterStateUpdated(static function (mixed $state, Set $set): void {
                                        if (filled($state)) {
                                            $set('package_id', null);
                                            static::prefillRecipientFromConsolidation((int) $state, $set);
                                        }
                                    }),

                                Forms\Components\Select::make('package_id')
                                    ->label('O Paquete Individual Liquidado (Sin Consolidación)')
                                    ->native(false)
                                    ->searchable()
                                    ->live()
                                    ->prefixIcon('heroicon-o-cube')
                                    ->placeholder('Opcional si no pertenece a una consolidación')
                                    ->helperText('Úsalo únicamente para envíos directos de un paquete liquidado sin consolidación.')
                                    ->options(static fn (): array => static::availableIndividualPackageOptions())
                                    ->disabled(static fn (Get $get): bool => filled($get('consolidation_id')))
                                    ->afterStateUpdated(static function (mixed $state, Set $set): void {
                                        if (filled($state)) {
                                            static::prefillRecipientFromPackage((int) $state, $set);
                                        }
                                    }),
                            ]),
                    ]),

                Forms\Components\Section::make('Guía Internacional y Última Milla en Colombia')
                    ->description('Asigna la guía aérea/internacional hacia Colombia (o déjala vacía al crear para autogenerar IZPCO-XXXXX) y opcionalmente la guía nacional.')
                    ->icon('heroicon-o-paper-airplane')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('tracking_number')
                                    ->label('Guía de Despacho Internacional')
                                    ->required(static fn (string $operation): bool => $operation === 'edit')
                                    ->minLength(4)
                                    ->maxLength(100)
                                    ->prefixIcon('heroicon-o-qr-code')
                                    ->placeholder('Vacío = autogenerar IZPCO-XXXXX')
                                    ->helperText('Deja vacío al crear para generar guía automática o escribe el AWB/guía del courier.')
                                    ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                                Forms\Components\TextInput::make('carrier')
                                    ->label('Transportadora Internacional (Opcional)')
                                    ->default('IZIPrime Air Cargo')
                                    ->maxLength(80)
                                    ->prefixIcon('heroicon-o-globe-americas')
                                    ->placeholder('Ej: IZIPrime Air Cargo, Avianca Cargo, DHL')
                                    ->helperText('Operador del trayecto EE. UU. -> Colombia (opcional).'),

                                Forms\Components\Select::make('status')
                                    ->label('Estado del Despacho')
                                    ->options(AdminStatusBadge::shipmentFilterOptions())
                                    ->default(ShipmentStatus::Despachado->value)
                                    ->required()
                                    ->native(false)
                                    ->prefixIcon('heroicon-o-flag')
                                    ->helperText('Al pasar a Despachado o Entregado se sincronizan consolidación y paquetes.'),

                                Forms\Components\TextInput::make('secondary_tracking_number')
                                    ->label('Guía Nacional / Última Milla (Opcional)')
                                    ->minLength(4)
                                    ->maxLength(100)
                                    ->prefixIcon('heroicon-o-truck')
                                    ->placeholder('Ej: 70099887766')
                                    ->helperText('Guía asignada en Colombia para reparto urbano o nacional.')
                                    ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                                Forms\Components\TextInput::make('secondary_carrier')
                                    ->label('Transportadora Nacional (Opcional)')
                                    ->maxLength(80)
                                    ->prefixIcon('heroicon-o-building-office')
                                    ->placeholder('Ej: Coordinadora, Servientrega, Inter Rapidísimo')
                                    ->helperText('Empresa aliada de última milla en Colombia.'),

                                Forms\Components\DatePicker::make('estimated_delivery_at')
                                    ->label('Entrega Estimada en Colombia')
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->closeOnDateSelection()
                                    ->default(static fn (): string => now()->addDays(4)->format('Y-m-d'))
                                    ->prefixIcon('heroicon-o-calendar')
                                    ->helperText('Fecha aproximada visible para el cliente en /portal.'),
                            ]),

                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\Toggle::make('is_reshipment')
                                    ->label('Marcar como Reenvío / Reexpedición')
                                    ->default(false)
                                    ->inline(false)
                                    ->live()
                                    ->helperText('Actívalo si requiere reexpedición especial en destino.'),

                                Forms\Components\TextInput::make('reshipment_reason')
                                    ->label('Motivo de Reenvío')
                                    ->maxLength(255)
                                    ->columnSpan(2)
                                    ->placeholder('Ej: Cambio de ciudad destino o reexpedición intermunicipal')
                                    ->helperText('Detalle del reenvío para trazabilidad.')
                                    ->visible(static fn (Get $get): bool => (bool) $get('is_reshipment')),
                            ]),
                    ]),

                Forms\Components\Section::make('Datos de Entrega en Colombia (Opcionales)')
                    ->description('Información complementaria del destinatario y dirección nacional. Puedes completarla o actualizarla en cualquier momento.')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('recipient_name')
                                    ->label('Nombre del Destinatario (Opcional)')
                                    ->maxLength(150)
                                    ->prefixIcon('heroicon-o-user')
                                    ->placeholder('Ej: Alfonso Stevez')
                                    ->helperText('Persona que recibirá el envío en Colombia.'),

                                Forms\Components\TextInput::make('recipient_phone')
                                    ->label('Teléfono de Contacto (Opcional)')
                                    ->tel()
                                    ->maxLength(30)
                                    ->prefixIcon('heroicon-o-phone')
                                    ->placeholder('Ej: 300 123 4567')
                                    ->helperText('Celular para coordinación de entrega nacional.'),

                                Forms\Components\TextInput::make('destination_city_co')
                                    ->label('Ciudad Destino (Opcional)')
                                    ->maxLength(120)
                                    ->prefixIcon('heroicon-o-building-office-2')
                                    ->placeholder('Ej: Bogotá D.C., Medellín, Cali')
                                    ->helperText('Ciudad o municipio final en Colombia.'),

                                Forms\Components\TextInput::make('destination_address_co')
                                    ->label('Dirección de Entrega en Colombia (Opcional)')
                                    ->maxLength(255)
                                    ->columnSpan(2)
                                    ->prefixIcon('heroicon-o-map-pin')
                                    ->placeholder('Ej: Carrera 50 # 134-50 Apto 301')
                                    ->helperText('Dirección física donde se entregará el envío.'),

                                Forms\Components\TextInput::make('initial_location')
                                    ->label('Ubicación de Salida (Opcional)')
                                    ->default('Bodega Miami, FL')
                                    ->maxLength(150)
                                    ->visible(static fn (string $operation): bool => $operation === 'create')
                                    ->prefixIcon('heroicon-o-globe-americas')
                                    ->placeholder('Ej: Bodega Miami, FL')
                                    ->helperText('Ubicación registrada en el hito inicial.'),

                                Forms\Components\Textarea::make('notes')
                                    ->label('Observaciones (Opcional)')
                                    ->rows(2)
                                    ->maxLength(1000)
                                    ->columnSpanFull()
                                    ->placeholder('Ej: Vuelo programado MIA -> BOG, embalaje verificado sin novedades.')
                                    ->helperText('Notas operativas opcionales.'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('dispatched_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('tracking_number')
                    ->label('Guía de Seguimiento')
                    ->description(static function (Shipment $record): string {
                        $base = $record->carrier ?? 'IZIPrime Air Cargo';

                        return filled($record->secondary_tracking_number)
                            ? "{$base} · Nac: {$record->secondary_tracking_number}"
                            : $base;
                    })
                    ->searchable(['tracking_number', 'secondary_tracking_number', 'code', 'carrier'])
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Número de guía copiado')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.locker_code')
                    ->label('Casillero / Cliente')
                    ->badge()
                    ->color('blue')
                    ->description(static fn (Shipment $record): string => $record->user?->name ?? '—')
                    ->searchable(['user.locker_code', 'user.name'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('liquidation.code')
                    ->label('Factura / Peso')
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-m-document-text')
                    ->placeholder('Sin factura')
                    ->description(static function (Shipment $record): ?string {
                        if ($record->package !== null) {
                            return "1 caja · {$record->package->weight_lb} lb";
                        }

                        if ($record->consolidation !== null) {
                            return "{$record->consolidation->total_packages} caja(s) · {$record->consolidation->billable_weight_lb} lb";
                        }

                        return null;
                    })
                    ->searchable(['liquidation.code']),

                Tables\Columns\TextColumn::make('destination_city_co')
                    ->label('Destino CO')
                    ->placeholder('Por definir')
                    ->description(static fn (Shipment $record): string => $record->recipient_name ?? ($record->user?->name ?? '—'))
                    ->searchable(['destination_city_co', 'recipient_name'])
                    ->sortable(),

                Tables\Columns\SelectColumn::make('status')
                    ->label('Estado (1 clic)')
                    ->options(AdminStatusBadge::shipmentFilterOptions())
                    ->selectablePlaceholder(false)
                    ->getStateUsing(static fn (Shipment $record): string => $record->status?->value ?? ShipmentStatus::Despachado->value)
                    ->rules(['required', Rule::in(ShipmentStatus::values())])
                    ->updateStateUsing(static function (Shipment $record, mixed $state): string {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            Notification::make()
                                ->title('Sesión no válida')
                                ->danger()
                                ->send();

                            return (string) ($record->status?->value ?? ShipmentStatus::Despachado->value);
                        }

                        try {
                            $newStatus = ShipmentStatus::from((string) $state);
                            app(ShipmentTrackingService::class)->recordMilestone($record, $operator, [
                                'status' => $newStatus->value,
                            ]);

                            Notification::make()
                                ->title("{$record->tracking_number} → {$newStatus->label()}")
                                ->body($newStatus->description())
                                ->icon('heroicon-o-check-circle')
                                ->success()
                                ->send();

                            return $newStatus->value;
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo actualizar el estado')
                                ->body($message)
                                ->danger()
                                ->send();

                            return (string) ($record->status?->value ?? ShipmentStatus::Despachado->value);
                        }
                    })
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado del Despacho')
                    ->options(AdminStatusBadge::shipmentFilterOptions()),

                Tables\Filters\TernaryFilter::make('is_reshipment')
                    ->label('Reenvíos')
                    ->placeholder('Todos')
                    ->trueLabel('Solo reenvíos')
                    ->falseLabel('Flujo estándar'),
            ])
            ->actions([
                static::makeRecordMilestoneAction(),
                static::makeMarkDeliveredAction(),

                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver línea de tiempo y paquetes'),

                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar despacho'),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('bulk_change_status')
                    ->label('Cambiar Estado en Lote')
                    ->icon('heroicon-o-arrow-path')
                    ->color('primary')
                    ->deselectRecordsAfterCompletion()
                    ->modalHeading('Cambiar Estado de Guías Seleccionadas')
                    ->modalDescription('Solo el nuevo estado es obligatorio; ubicación, guía nacional y observaciones son opcionales.')
                    ->modalSubmitActionLabel('Actualizar estado')
                    ->form(static::milestoneFormSchema())
                    ->action(static function (Collection $records, array $data, Tables\Actions\BulkAction $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            $action->halt();

                            return;
                        }

                        try {
                            $updated = app(ShipmentTrackingService::class)->bulkChangeStatus(
                                shipmentIds: $records->pluck('id')->all(),
                                operator: $operator,
                                data: $data,
                            );

                            Notification::make()
                                ->title("Estado actualizado en {$updated} guía(s)")
                                ->icon('heroicon-o-check-circle')
                                ->success()
                                ->send();
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('Error al actualizar estado')
                                ->body($message)
                                ->danger()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->emptyStateIcon('heroicon-o-paper-airplane')
            ->emptyStateHeading('Aún no hay despachos registrados hacia Colombia')
            ->emptyStateDescription('Vincula consolidaciones o paquetes liquidados a una guía internacional o nacional para activar la trazabilidad de entrega al cliente.')
            ->emptyStateActions([
                Tables\Actions\Action::make('import_guides')
                    ->label('Importar Guías (ControlBox)')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->controlboxExcelEnabled())
                    ->url(ImportExternalGuidesPage::getUrl()),

                Tables\Actions\CreateAction::make()
                    ->label('Registrar Guía Propia')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->ownGuidesEnabled()),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Resumen del Despacho Internacional / Nacional')
                    ->icon('heroicon-o-paper-airplane')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('tracking_number')
                                    ->label('Guía de Seguimiento')
                                    ->icon('heroicon-o-qr-code')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado Actual')
                                    ->badge()
                                    ->formatStateUsing(static fn (ShipmentStatus|string|null $state): string => AdminStatusBadge::shipmentLabel($state))
                                    ->color(static fn (ShipmentStatus|string|null $state): string => AdminStatusBadge::shipmentColor($state))
                                    ->icon(static fn (ShipmentStatus|string|null $state): string => AdminStatusBadge::shipmentIcon($state)),

                                Infolists\Components\TextEntry::make('liquidation.code')
                                    ->label('Factura (Cobro)')
                                    ->badge()
                                    ->color('gray')
                                    ->placeholder('Sin factura'),

                                Infolists\Components\TextEntry::make('carrier')
                                    ->label('Transportadora')
                                    ->placeholder('IZIPrime Air Cargo'),

                                Infolists\Components\TextEntry::make('user.locker_code')
                                    ->label('Casillero')
                                    ->badge()
                                    ->color('blue'),

                                Infolists\Components\TextEntry::make('user.name')
                                    ->label('Cliente'),

                                Infolists\Components\TextEntry::make('package.weight_lb')
                                    ->label('Peso de la Guía')
                                    ->suffix(' lb')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('secondary_tracking_number')
                                    ->label('Guía Nacional Colombia')
                                    ->placeholder('Sin asignar')
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('secondary_carrier')
                                    ->label('Transportadora Nacional')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('dispatched_at')
                                    ->label('Fecha Despacho')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('Pendiente'),

                                Infolists\Components\TextEntry::make('delivered_at')
                                    ->label('Fecha Entrega Final')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('En tránsito'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Destinatario y Dirección en Colombia')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('recipient_name')
                                    ->label('Destinatario')
                                    ->placeholder('Por definir'),

                                Infolists\Components\TextEntry::make('recipient_phone')
                                    ->label('Teléfono')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('destination_city_co')
                                    ->label('Ciudad Destino')
                                    ->placeholder('Por definir'),

                                Infolists\Components\TextEntry::make('estimated_delivery_at')
                                    ->label('Entrega Estimada')
                                    ->date('d/m/Y')
                                    ->placeholder('Por confirmar'),

                                Infolists\Components\TextEntry::make('destination_address_co')
                                    ->label('Dirección en Colombia')
                                    ->placeholder('Por definir')
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('notes')
                                    ->label('Observaciones')
                                    ->placeholder('Sin observaciones')
                                    ->columnSpan(2),
                            ]),
                    ]),

                Infolists\Components\Section::make('Guías / Paquetes Incluidos en este Despacho')
                    ->icon('heroicon-o-cube')
                    ->visible(static fn (Shipment $record): bool => ($record->consolidation?->packages?->isNotEmpty() ?? false) || $record->package !== null)
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('included_packages')
                            ->label('')
                            ->getStateUsing(static function (Shipment $record) {
                                if ($record->package !== null) {
                                    return collect([$record->package]);
                                }

                                if ($record->consolidation !== null && $record->consolidation->packages->isNotEmpty()) {
                                    return $record->consolidation->packages;
                                }

                                return collect();
                            })
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('warehouse_code')
                                            ->label('Código Bodega')
                                            ->badge()
                                            ->color('blue'),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Guía Origen EE. UU.')
                                            ->copyable()
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('weight_lb')
                                            ->label('Peso')
                                            ->suffix(' lb'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Estado')
                                            ->badge()
                                            ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::label($state))
                                            ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state))
                                            ->icon(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::icon($state)),
                                    ]),
                            ]),
                    ]),

                Infolists\Components\Section::make('Línea de Tiempo e Historial de Hitos')
                    ->description('Trazabilidad cronológica completa del envío.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('all_timeline_events')
                            ->label('')
                            ->getStateUsing(static fn (Shipment $record) => ShipmentEvent::query()
                                ->where(static function (Builder $query) use ($record): void {
                                    $query->where('shipment_id', $record->getKey());

                                    if ($record->package_id !== null) {
                                        $query->orWhere('package_id', $record->package_id);
                                    } elseif ($record->consolidation_id !== null) {
                                        $query->orWhere('consolidation_id', $record->consolidation_id);
                                    }
                                })
                                ->chronological()
                                ->get())
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('occurred_at')
                                            ->label('Fecha y Hora')
                                            ->dateTime('d/m/Y H:i')
                                            ->icon('heroicon-o-calendar')
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Hito / Estado')
                                            ->badge()
                                            ->formatStateUsing(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? $shipmentMilestone->label()
                                                    : AdminStatusBadge::label($state);
                                            })
                                            ->color(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? AdminStatusBadge::shipmentColor($shipmentMilestone)
                                                    : AdminStatusBadge::color($state);
                                            })
                                            ->icon(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? AdminStatusBadge::shipmentIcon($shipmentMilestone)
                                                    : AdminStatusBadge::icon($state);
                                            }),

                                        Infolists\Components\TextEntry::make('location')
                                            ->label('Ubicación / Hito')
                                            ->placeholder('—')
                                            ->icon('heroicon-o-map-pin'),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Guía')
                                            ->placeholder('—')
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Observación')
                                            ->columnSpan(3),

                                        Infolists\Components\TextEntry::make('is_public')
                                            ->label('Visibilidad')
                                            ->badge()
                                            ->formatStateUsing(static fn (bool $state): string => $state ? 'Visible cliente' : 'Interno')
                                            ->color(static fn (bool $state): string => $state ? 'success' : 'gray'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return list<Forms\Components\Component>
     */
    public static function milestoneFormSchema(): array
    {
        return [
            Forms\Components\Radio::make('status')
                ->label('Nuevo Estado de la Guía')
                ->options(AdminStatusBadge::shipmentFilterOptions())
                ->descriptions(ShipmentStatus::descriptionsMap())
                ->columns(2)
                ->required(),

            Forms\Components\Section::make('Detalles opcionales (ubicación, guía nacional, observación)')
                ->collapsible()
                ->collapsed()
                ->schema([
                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\TextInput::make('location')
                                ->label('Ubicación / Hito (Opcional)')
                                ->maxLength(150)
                                ->placeholder('Ej: Aduana Bogotá, Bodega Bogotá'),

                            Forms\Components\DateTimePicker::make('occurred_at')
                                ->label('Fecha y Hora (Opcional)')
                                ->seconds(false)
                                ->default(now()),

                            Forms\Components\TextInput::make('secondary_tracking_number')
                                ->label('Guía Nacional Última Milla (Opcional)')
                                ->maxLength(100)
                                ->placeholder('Ej: 700123456789')
                                ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                            Forms\Components\TextInput::make('secondary_carrier')
                                ->label('Transportadora Nacional (Opcional)')
                                ->maxLength(80)
                                ->placeholder('Ej: Coordinadora, Servientrega'),

                            Forms\Components\Textarea::make('description')
                                ->label('Observación (Opcional)')
                                ->rows(2)
                                ->maxLength(1000)
                                ->columnSpanFull()
                                ->placeholder('Opcional: si lo dejas vacío se registra automáticamente el significado oficial de la etapa.'),

                            Forms\Components\Toggle::make('is_public')
                                ->label('Mostrar actualización al cliente en /portal')
                                ->default(true)
                                ->columnSpanFull(),
                        ]),
                ]),
        ];
    }

    public static function makeRecordMilestoneAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('record_milestone')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->iconButton()
            ->color('primary')
            ->tooltip('Agregar observación / guía nacional')
            ->modalHeading(static fn (Shipment $record): string => "Cambiar Estado de Guía · {$record->tracking_number}")
            ->modalDescription(static function (Shipment $record): string {
                $dest = $record->destination_city_co ?: 'Colombia';
                $client = $record->recipient_name ?? ($record->user?->name ?? 'Cliente');

                return "Cliente: {$client} · Destino: {$dest}";
            })
            ->modalSubmitActionLabel('Guardar estado')
            ->fillForm(static fn (Shipment $record): array => [
                'status' => static::suggestNextStatus($record->status)->value,
                'occurred_at' => now(),
                'location' => '',
                'secondary_tracking_number' => $record->secondary_tracking_number,
                'secondary_carrier' => $record->secondary_carrier,
                'description' => '',
                'is_public' => true,
            ])
            ->form(static::milestoneFormSchema())
            ->action(static function (Shipment $record, array $data, Tables\Actions\Action $action): void {
                $operator = auth()->user();

                if (! $operator instanceof User) {
                    $action->halt();

                    return;
                }

                try {
                    $event = app(ShipmentTrackingService::class)->recordMilestone($record, $operator, $data);
                    $statusLabel = $event->milestoneShipmentStatus()?->label() ?? 'Actualizado';

                    Notification::make()
                        ->title("Estado actualizado · {$record->tracking_number}")
                        ->body("Nuevo estado: {$statusLabel}.")
                        ->icon('heroicon-o-check-circle')
                        ->success()
                        ->send();
                } catch (ValidationException|AuthorizationException $exception) {
                    $message = $exception instanceof ValidationException
                        ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        : $exception->getMessage();

                    Notification::make()
                        ->title('Error al actualizar estado')
                        ->body($message)
                        ->danger()
                        ->send();

                    $action->halt();
                }
            });
    }

    public static function makeMarkDeliveredAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('mark_delivered')
            ->icon('heroicon-o-check-badge')
            ->iconButton()
            ->color('success')
            ->tooltip('Marcar como Entregado en Colombia')
            ->visible(static fn (Shipment $record): bool => $record->status !== ShipmentStatus::Entregado)
            ->requiresConfirmation()
            ->modalHeading(static fn (Shipment $record): string => "Cerrar Entrega · {$record->tracking_number}")
            ->modalDescription(static function (Shipment $record): string {
                $dest = $record->destination_city_co ?: 'Colombia';

                return "Se marcará la guía como Entregada en {$dest}.";
            })
            ->modalSubmitActionLabel('Confirmar entrega')
            ->action(static function (Shipment $record, Tables\Actions\Action $action): void {
                $operator = auth()->user();

                if (! $operator instanceof User) {
                    $action->halt();

                    return;
                }

                try {
                    $dest = $record->destination_city_co ? "{$record->destination_city_co}, Colombia" : 'Colombia';
                    $recipient = $record->recipient_name ?? ($record->user?->name ?? 'el destinatario');

                    app(ShipmentTrackingService::class)->recordMilestone($record, $operator, [
                        'status' => ShipmentStatus::Entregado,
                        'occurred_at' => now(),
                        'location' => $dest,
                        'description' => "Envío entregado satisfactoriamente a {$recipient} en destino.",
                        'is_public' => true,
                    ]);

                    Notification::make()
                        ->title("Guía {$record->tracking_number} marcada como Entregada")
                        ->icon('heroicon-o-check-badge')
                        ->success()
                        ->send();
                } catch (ValidationException|AuthorizationException $exception) {
                    $message = $exception instanceof ValidationException
                        ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        : $exception->getMessage();

                    Notification::make()
                        ->title('No se pudo cerrar la entrega')
                        ->body($message)
                        ->danger()
                        ->send();

                    $action->halt();
                }
            });
    }

    public static function suggestNextStatus(?ShipmentStatus $current): ShipmentStatus
    {
        return match ($current) {
            ShipmentStatus::Pendiente => ShipmentStatus::Despachado,
            ShipmentStatus::Despachado => ShipmentStatus::EnTransito,
            ShipmentStatus::EnTransito => ShipmentStatus::EnAduana,
            ShipmentStatus::EnAduana => ShipmentStatus::EnReparto,
            ShipmentStatus::EnReparto, ShipmentStatus::Reenviado => ShipmentStatus::Entregado,
            default => ShipmentStatus::EnTransito,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function availableConsolidationOptions(): array
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return Consolidation::query()
            ->with(['user:id,name,locker_code', 'latestLiquidation'])
            ->forWarehouse($warehouseId)
            ->whereIn('status', [
                ConsolidationStatus::Consolidada->value,
                ConsolidationStatus::Liquidada->value,
            ])
            ->whereHas('liquidations', static function (Builder $query): void {
                $query->where('status', '!=', LiquidationStatus::Anulada->value);
            })
            ->whereDoesntHave('shipments', static function (Builder $query): void {
                $query->where('status', '!=', ShipmentStatus::Devuelto->value);
            })
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(static function (Consolidation $con): array {
                $locker = $con->user?->locker_code ?? 'SIN-CAS';
                $client = $con->user?->name ?? 'Cliente';
                $liqCode = $con->latestLiquidation?->code ?? 'LIQ';

                return [
                    $con->getKey() => "{$con->code} · {$locker} · {$client} ({$con->total_packages} cajas · {$con->billable_weight_lb} lb · {$liqCode})",
                ];
            })
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function availableIndividualPackageOptions(): array
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return Package::query()
            ->with(['user:id,name,locker_code'])
            ->forWarehouse($warehouseId)
            ->whereNull('consolidation_id')
            ->whereNotNull('user_id')
            ->whereNotIn('status', [
                LogisticsStatus::Despachado->value,
                LogisticsStatus::Entregado->value,
            ])
            ->whereHas('liquidations', static function (Builder $query): void {
                $query->where('status', '!=', LiquidationStatus::Anulada->value);
            })
            ->whereDoesntHave('shipments', static function (Builder $query): void {
                $query->where('status', '!=', ShipmentStatus::Devuelto->value);
            })
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(static function (Package $pkg): array {
                $locker = $pkg->user?->locker_code ?? 'SIN-CAS';
                $client = $pkg->user?->name ?? 'Cliente';

                return [
                    $pkg->getKey() => "{$pkg->warehouse_code} · {$pkg->tracking_number} ({$locker} · {$client} · {$pkg->weight_lb} lb)",
                ];
            })
            ->all();
    }

    public static function prefillRecipientFromConsolidation(int $consolidationId, Set $set): void
    {
        $consolidation = Consolidation::query()
            ->with(['user', 'warehouse', 'latestLiquidation'])
            ->find($consolidationId);

        if (! $consolidation instanceof Consolidation || $consolidation->user === null) {
            return;
        }

        $client = $consolidation->user;
        $snapshotCity = null;
        $snapshot = $consolidation->latestLiquidation?->calculation_snapshot;

        if (is_array($snapshot) && isset($snapshot['guides']) && is_array($snapshot['guides'])) {
            foreach ($snapshot['guides'] as $guide) {
                if (is_array($guide) && ! empty($guide['destination_city_co'])) {
                    $snapshotCity = (string) $guide['destination_city_co'];
                    break;
                }
            }
        }

        $set('recipient_name', $client->name);
        $set('recipient_phone', (string) ($client->phone ?? ''));
        $set('destination_city_co', (string) ($client->city_co ?: ($snapshotCity ?? '')));
        $set('destination_address_co', (string) ($client->address_co ?? ''));

        if ($consolidation->warehouse !== null) {
            $set('initial_location', $consolidation->warehouse->locationLabel());
        }
    }

    public static function prefillRecipientFromPackage(int $packageId, Set $set): void
    {
        $package = Package::query()
            ->with(['user', 'warehouse'])
            ->find($packageId);

        if (! $package instanceof Package || $package->user === null) {
            return;
        }

        $client = $package->user;
        $set('recipient_name', $client->name);
        $set('recipient_phone', (string) ($client->phone ?? ''));
        $set('destination_city_co', (string) ($client->city_co ?? ''));
        $set('destination_address_co', (string) ($client->address_co ?? ''));

        if ($package->warehouse !== null) {
            $set('initial_location', $package->warehouse->locationLabel());
        }
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShipments::route('/'),
            'create' => Pages\CreateShipment::route('/create'),
            'view' => Pages\ViewShipment::route('/{record}'),
            'edit' => Pages\EditShipment::route('/{record}/edit'),
        ];
    }
}
