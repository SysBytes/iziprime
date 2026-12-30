<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\ConsolidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\ConsolidationResource\Pages;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\Consolidation;
use App\Models\Package;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\LiquidationCalculatorService;
use App\Services\LogisticsCleanupService;
use App\Services\OperationalSettingsService;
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
use Illuminate\Validation\ValidationException;

class ConsolidationResource extends Resource
{
    protected static ?string $model = Consolidation::class;

    protected static ?string $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?string $navigationGroup = 'Guías';

    protected static ?string $navigationLabel = 'Consolidaciones Manuales';

    protected static ?string $modelLabel = 'Consolidación';

    protected static ?string $pluralModelLabel = 'Consolidaciones';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'code';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega())
            && app(OperationalSettingsService::class)->ownGuidesEnabled();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();
        $count = Consolidation::query()
            ->forWarehouse($warehouseId)
            ->whereHas('latestLiquidation', static fn (Builder $query): Builder => $query->pendingPayment())
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'indigo';
    }

    public static function getEloquentQuery(): Builder
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return parent::getEloquentQuery()
            ->with(['user', 'warehouse', 'latestLiquidation', 'createdBy'])
            ->forWarehouse($warehouseId);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['user', 'latestLiquidation']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'code',
            'content_description',
            'user.name',
            'user.locker_code',
            'user.email',
        ];
    }

    /**
     * @param  Consolidation  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Cliente' => $record->user !== null ? "{$record->user->locker_code} · {$record->user->name}" : '—',
            'Cajas / Peso' => "{$record->total_packages} caja(s) · {$record->billable_weight_lb} lb",
            'Estado' => AdminStatusBadge::consolidationLabel($record->status),
        ];
    }

    public static function form(Form $form): Form
    {
        $defaultRate = (float) config('iziprime.liquidation.default_rate_per_lb_usd', 3.00);
        $defaultTrm = (float) config('iziprime.liquidation.default_trm_cop', 4200.00);

        return $form
            ->schema([
                Forms\Components\Tabs::make('consolidacion_tabs')
                    ->columnSpanFull()
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Cliente y Paquetes')
                            ->icon('heroicon-o-cube')
                            ->schema([
                                Forms\Components\Section::make('Selección de Cliente y Cajas En Bodega')
                                    ->description('Solo puedes consolidar paquetes que pertenezcan al mismo cliente y estén disponibles en estado En Bodega.')
                                    ->icon('heroicon-o-squares-plus')
                                    ->schema([
                                        Forms\Components\Select::make('user_id')
                                            ->label('Cliente / Casillero')
                                            ->required()
                                            ->searchable()
                                            ->live()
                                            ->placeholder('Busca por casillero (IZP-0001), nombre o correo')
                                            ->getSearchResultsUsing(static function (string $search): array {
                                                $term = trim($search);

                                                return User::query()
                                                    ->clientes()
                                                    ->active()
                                                    ->where(function (Builder $query) use ($term): void {
                                                        $query->where('locker_code', 'like', "%{$term}%")
                                                            ->orWhere('name', 'like', "%{$term}%")
                                                            ->orWhere('email', 'like', "%{$term}%");
                                                    })
                                                    ->orderBy('locker_code')
                                                    ->limit(25)
                                                    ->get()
                                                    ->mapWithKeys(static function (User $client): array {
                                                        $availableCount = Package::query()
                                                            ->forUser((int) $client->getKey())
                                                            ->availableForConsolidation()
                                                            ->count();

                                                        return [
                                                            $client->getKey() => "{$client->locker_code} · {$client->name} ({$availableCount} en bodega)",
                                                        ];
                                                    })
                                                    ->all();
                                            })
                                            ->getOptionLabelUsing(static function (mixed $value): ?string {
                                                $client = User::query()->find($value);

                                                return $client !== null
                                                    ? "{$client->locker_code} · {$client->name} ({$client->email})"
                                                    : null;
                                            })
                                            ->afterStateUpdated(static function (Set $set, Get $get): void {
                                                $set('package_ids', []);
                                                $set('boxes_count', 0);
                                                $set('billable_weight_lb', '0.00');
                                                $set('declared_value_usd', '0.00');
                                                static::recalculateFormTotals($get, $set);
                                            })
                                            ->helperText('El listado muestra cuántos paquetes disponibles en bodega tiene cada cliente.'),

                                        Forms\Components\CheckboxList::make('package_ids')
                                            ->label('Paquetes Disponibles En Bodega')
                                            ->required()
                                            ->live()
                                            ->columns(2)
                                            ->bulkToggleable()
                                            ->options(static function (Get $get): array {
                                                $clientId = $get('user_id');

                                                if (blank($clientId)) {
                                                    return [];
                                                }

                                                return Package::query()
                                                    ->forUser((int) $clientId)
                                                    ->availableForConsolidation()
                                                    ->with('warehouse')
                                                    ->orderBy('received_at')
                                                    ->get()
                                                    ->mapWithKeys(static function (Package $package): array {
                                                        $weight = number_format($package->billableWeightLb(), 2, '.', ',');
                                                        $value = number_format((float) ($package->declared_value_usd ?? 0), 2, '.', ',');
                                                        $warehouse = $package->warehouse?->code ?? 'MIA';

                                                        return [
                                                            $package->getKey() => "{$package->warehouse_code} [{$warehouse}] · {$package->tracking_number} ({$weight} lb · \${$value})",
                                                        ];
                                                    })
                                                    ->all();
                                            })
                                            ->afterStateUpdated(static function (mixed $state, Get $get, Set $set): void {
                                                static::syncSelectedPackagesMetrics($state, $get, $set);
                                            })
                                            ->helperText('Marca las cajas que viajarán agrupadas. Al seleccionar, se suman #CAJAS y PESO automáticamente.'),
                                    ]),
                            ]),

                        Forms\Components\Tabs\Tab::make('Liquidación Financiera (USD / COP)')
                            ->icon('heroicon-o-calculator')
                            ->schema([
                                Forms\Components\Section::make('Parámetros de Peso y Tarifas')
                                    ->description('Los totales en USD y COP se recalculan en tiempo real y quedarán congelados para auditoría histórica.')
                                    ->icon('heroicon-o-banknotes')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\TextInput::make('boxes_count')
                                                    ->label('#CAJAS')
                                                    ->numeric()
                                                    ->default(0)
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->prefixIcon('heroicon-o-cube')
                                                    ->helperText('Cantidad de paquetes agrupados.'),

                                                Forms\Components\TextInput::make('billable_weight_lb')
                                                    ->label('PESO Facturable (lb)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0.01)
                                                    ->step('0.01')
                                                    ->default('0.00')
                                                    ->suffix('lb')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('Ej: 8.50')
                                                    ->helperText('Suma de libras de las cajas; puedes ajustarlo tras el reempaque.'),

                                                Forms\Components\TextInput::make('rate_per_lb_usd')
                                                    ->label('Tarifa por Libra (USD)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->default(number_format($defaultRate, 2, '.', ''))
                                                    ->prefix('$')
                                                    ->suffix('USD/lb')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('Ej: 3.00')
                                                    ->helperText('Tarifa acordada por libra.'),

                                                Forms\Components\TextInput::make('insurance_usd')
                                                    ->label('Seguro (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('0.00')
                                                    ->helperText('Prima de seguro declarada en dólares.'),

                                                Forms\Components\TextInput::make('repack_usd')
                                                    ->label('Reempaque (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('0.00')
                                                    ->helperText('Costo operativo de consolidación/reempaque.'),

                                                Forms\Components\TextInput::make('reshipping_usd')
                                                    ->label('Reexpedición (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('0.00')
                                                    ->helperText('Cargo adicional por reexpedición nacional/especial.'),
                                            ]),
                                    ]),

                                Forms\Components\Section::make('Conversión TRM y Totales Calculados')
                                    ->icon('heroicon-o-currency-dollar')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\TextInput::make('exchange_rate_cop')
                                                    ->label('TRM Aplicada (COP)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(1)
                                                    ->step('0.01')
                                                    ->default(number_format($defaultTrm, 2, '.', ''))
                                                    ->prefix('$')
                                                    ->suffix('COP')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->placeholder('Ej: 4200.00')
                                                    ->helperText('Esta TRM quedará congelada en la liquidación.'),

                                                Forms\Components\TextInput::make('freight_usd')
                                                    ->label('Flete Base (USD)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->helperText('PESO × Tarifa por Libra.'),

                                                Forms\Components\TextInput::make('declared_value_usd')
                                                    ->label('Valor Declarado Cajas (USD)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->helperText('Suma comercial de los paquetes seleccionados.'),

                                                Forms\Components\TextInput::make('total_usd')
                                                    ->label('Total a Cobrar (USD)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->default('0.00')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->helperText('Flete + Seguro + Reempaque + Reexpedición.'),

                                                Forms\Components\TextInput::make('total_cop')
                                                    ->label('Total a Cobrar (COP)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->default('0')
                                                    ->prefix('$')
                                                    ->suffix('COP')
                                                    ->columnSpan(2)
                                                    ->helperText('Total USD × TRM, redondeado al peso colombiano entero.'),
                                            ]),
                                    ]),
                            ]),

                        Forms\Components\Tabs\Tab::make('Pago y Contenido')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Forms\Components\Section::make('Estado de Pago y Detalle de Contenido')
                                    ->icon('heroicon-o-document-text')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\Select::make('payment_status')
                                                    ->label('Estado de Pago')
                                                    ->options(PaymentStatus::options())
                                                    ->default(PaymentStatus::Pendiente->value)
                                                    ->required()
                                                    ->native(false)
                                                    ->live()
                                                    ->prefixIcon('heroicon-o-credit-card'),

                                                Forms\Components\TextInput::make('payment_method')
                                                    ->label('Método de Pago')
                                                    ->maxLength(60)
                                                    ->placeholder('Ej: Transferencia Bancolombia, Nequi, Efectivo')
                                                    ->visible(static fn (Get $get): bool => $get('payment_status') !== PaymentStatus::Pendiente->value),

                                                Forms\Components\TextInput::make('payment_reference')
                                                    ->label('Referencia / Comprobante')
                                                    ->maxLength(120)
                                                    ->placeholder('Ej: COMP-884120')
                                                    ->visible(static fn (Get $get): bool => $get('payment_status') !== PaymentStatus::Pendiente->value),
                                            ]),

                                        Forms\Components\Grid::make(2)
                                            ->schema([
                                                Forms\Components\Textarea::make('content_description')
                                                    ->label('Descripción del Contenido Consolidado')
                                                    ->rows(3)
                                                    ->maxLength(2000)
                                                    ->placeholder('Ej: 2 pares de tenis deportivos, 1 smartwatch y accesorios electrónicos')
                                                    ->helperText('Descripción general para manifiesto de carga y aduana.'),

                                                Forms\Components\Textarea::make('warehouse_notes')
                                                    ->label('Notas Operativas de Bodega / Liquidación')
                                                    ->rows(3)
                                                    ->maxLength(2000)
                                                    ->placeholder('Ej: Se unificaron 2 cajas en empaque único reforzado.')
                                                    ->helperText('Observaciones internas sobre el armado o cobro.'),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('consolidated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('Consolidación')
                    ->description(static fn (Consolidation $record): string => sprintf(
                        '%d caja(s) · %s lb',
                        $record->total_packages,
                        number_format((float) $record->billable_weight_lb, 2, '.', ','),
                    ))
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.locker_code')
                    ->label('Casillero / Cliente')
                    ->badge()
                    ->color('blue')
                    ->description(static fn (Consolidation $record): string => $record->user?->name ?? '—')
                    ->searchable(['user.locker_code', 'user.name', 'user.email'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationLabel($state))
                    ->color(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationColor($state))
                    ->icon(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationIcon($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('latestLiquidation.total_usd')
                    ->label('Total USD / COP')
                    ->formatStateUsing(static fn (mixed $state): string => $state !== null
                        ? 'USD $' . number_format((float) $state, 2, '.', ',')
                        : '—')
                    ->description(static function (Consolidation $record): ?string {
                        $liq = $record->latestLiquidation;
                        if ($liq === null) {
                            return null;
                        }

                        return 'COP $' . number_format((float) ($liq->total_cop ?? 0), 0, ',', '.') . " · {$liq->code}";
                    }),

                Tables\Columns\TextColumn::make('latestLiquidation.payment_status')
                    ->label('Pago')
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentShortLabel($state))
                    ->color(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentColor($state))
                    ->icon(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentIcon($state)),

                Tables\Columns\TextColumn::make('consolidated_at')
                    ->label('Fecha')
                    ->dateTime('d/m/y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado Consolidación')
                    ->options(AdminStatusBadge::consolidationFilterOptions()),

                Tables\Filters\SelectFilter::make('payment_status')
                    ->label('Estado de Pago')
                    ->options(AdminStatusBadge::paymentFilterOptions())
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'latestLiquidation',
                            static fn (Builder $subQuery): Builder => $subQuery->where('payment_status', $value),
                        );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver detalle y liquidación'),

                Tables\Actions\Action::make('dispatch_shipment')
                    ->icon('heroicon-o-paper-airplane')
                    ->iconButton()
                    ->color('primary')
                    ->tooltip('Despachar hacia Colombia')
                    ->visible(static fn (Consolidation $record): bool => in_array($record->status, [
                        ConsolidationStatus::Consolidada,
                        ConsolidationStatus::Liquidada,
                    ], true) && $record->latestLiquidation !== null && ! $record->shipments()->where('status', '!=', ShipmentStatus::Devuelto->value)->exists())
                    ->url(static fn (Consolidation $record): string => ShipmentResource::getUrl('create', [
                        'consolidation_id' => $record->getKey(),
                    ])),

                Tables\Actions\Action::make('open_liquidation')
                    ->icon('heroicon-o-banknotes')
                    ->iconButton()
                    ->color('success')
                    ->tooltip('Gestionar liquidación y pago')
                    ->visible(static fn (Consolidation $record): bool => $record->latestLiquidation !== null)
                    ->url(static fn (Consolidation $record): string => LiquidationResource::getUrl('edit', [
                        'record' => $record->latestLiquidation,
                    ])),

                Tables\Actions\Action::make('cleanup_consolidation')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->color('danger')
                    ->tooltip('Limpiar / revertir consolidación')
                    ->visible(static fn (Consolidation $record): bool => $record->status !== ConsolidationStatus::Entregada
                        && $record->latestLiquidation?->payment_status !== PaymentStatus::Pagado)
                    ->modalHeading(static fn (Consolidation $record): string => "Limpiar Consolidación · {$record->code}")
                    ->modalSubmitActionLabel('Confirmar limpieza')
                    ->form(LiquidationResource::cleanupModeFormSchema())
                    ->action(static function (Consolidation $record, array $data, Tables\Actions\Action $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            $action->halt();

                            return;
                        }

                        try {
                            $deletePackages = ($data['cleanup_mode'] ?? 'release_packages') === 'delete_packages';
                            $summary = app(LogisticsCleanupService::class)->cleanConsolidations(
                                consolidationIds: [(int) $record->getKey()],
                                operator: $operator,
                                deletePackages: $deletePackages,
                            );

                            LiquidationResource::sendCleanupNotification($summary);
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo limpiar la consolidación')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('cleanup_selected_consolidations')
                    ->label('Limpiar / Revertir Consolidaciones')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->modalHeading('Limpiar / Revertir Consolidaciones Seleccionadas')
                    ->modalSubmitActionLabel('Confirmar limpieza')
                    ->form(LiquidationResource::cleanupModeFormSchema())
                    ->action(static function (Collection $records, array $data, Tables\Actions\BulkAction $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            $action->halt();

                            return;
                        }

                        try {
                            $deletePackages = ($data['cleanup_mode'] ?? 'release_packages') === 'delete_packages';
                            $summary = app(LogisticsCleanupService::class)->cleanConsolidations(
                                consolidationIds: $records->pluck('id')->all(),
                                operator: $operator,
                                deletePackages: $deletePackages,
                            );

                            LiquidationResource::sendCleanupNotification($summary);
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo completar la limpieza')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->emptyStateIcon('heroicon-o-squares-plus')
            ->emptyStateHeading('No hay consolidaciones registradas')
            ->emptyStateDescription('Agrupa múltiples paquetes En Bodega de un mismo cliente para calcular flete, seguro, reempaque y TRM.')
            ->emptyStateActions([
                Tables\Actions\CreateAction::make()
                    ->label('Crear consolidación')
                    ->icon('heroicon-o-plus'),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Resumen de Consolidación')
                    ->icon('heroicon-o-squares-plus')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('code')
                                    ->label('Código Consolidación')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('user.locker_code')
                                    ->label('Casillero')
                                    ->badge()
                                    ->color('blue'),

                                Infolists\Components\TextEntry::make('user.name')
                                    ->label('Cliente')
                                    ->icon('heroicon-o-user'),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado')
                                    ->badge()
                                    ->formatStateUsing(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationLabel($state))
                                    ->color(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationColor($state))
                                    ->icon(static fn (ConsolidationStatus|string|null $state): string => AdminStatusBadge::consolidationIcon($state)),

                                Infolists\Components\TextEntry::make('total_packages')
                                    ->label('#CAJAS')
                                    ->suffix(' caja(s)'),

                                Infolists\Components\TextEntry::make('billable_weight_lb')
                                    ->label('PESO Facturable')
                                    ->suffix(' lb'),

                                Infolists\Components\TextEntry::make('warehouse.locationLabel')
                                    ->label('Bodega Origen')
                                    ->getStateUsing(static fn (Consolidation $record): string => $record->warehouse?->locationLabel() ?? '—'),

                                Infolists\Components\TextEntry::make('declared_value_usd')
                                    ->label('Valor Declarado Total')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('consolidated_at')
                                    ->label('Fecha Consolidación')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('content_description')
                                    ->label('Descripción de Contenido')
                                    ->placeholder('Sin descripción')
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('warehouse_notes')
                                    ->label('Notas de Bodega')
                                    ->placeholder('Sin notas'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Liquidación Financiera Congelada')
                    ->icon('heroicon-o-banknotes')
                    ->visible(static fn (Consolidation $record): bool => $record->latestLiquidation !== null)
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('latestLiquidation.code')
                                    ->label('Código Liquidación')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('latestLiquidation.payment_status')
                                    ->label('Estado de Pago')
                                    ->badge()
                                    ->formatStateUsing(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentLabel($state))
                                    ->color(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentColor($state))
                                    ->icon(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentIcon($state)),

                                Infolists\Components\TextEntry::make('latestLiquidation.total_usd')
                                    ->label('Total USD')
                                    ->money('USD')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('latestLiquidation.total_cop')
                                    ->label('Total COP')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 0, ',', '.') . ' COP')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('latestLiquidation.rate_per_lb_usd')
                                    ->label('Tarifa / lb')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('latestLiquidation.freight_usd')
                                    ->label('Flete Base')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('latestLiquidation.insurance_usd')
                                    ->label('Seguro')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('latestLiquidation.repack_usd')
                                    ->label('Reempaque')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('latestLiquidation.reshipping_usd')
                                    ->label('Reexpedición')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('latestLiquidation.exchange_rate_cop')
                                    ->label('TRM Congelada')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 2, ',', '.') . ' COP'),

                                Infolists\Components\TextEntry::make('latestLiquidation.frozen_at')
                                    ->label('Congelada el')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('latestLiquidation.paid_at')
                                    ->label('Pagada el')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('Pendiente'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Paquetes Incluidos en esta Consolidación')
                    ->icon('heroicon-o-cube')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('packages')
                            ->label('')
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('warehouse_code')
                                            ->label('Código Bodega')
                                            ->weight('bold')
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Tracking EE. UU.')
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('weight_lb')
                                            ->label('Peso Real')
                                            ->suffix(' lb')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Estado')
                                            ->badge()
                                            ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::shortLabel($state))
                                            ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state)),
                                    ]),
                            ]),
                    ]),

                Infolists\Components\Section::make('Historial de Eventos')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('timeline_events')
                            ->label('')
                            ->getStateUsing(static fn (Consolidation $record) => $record->timelineEvents())
                            ->schema([
                                Infolists\Components\Grid::make(3)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('occurred_at')
                                            ->label('Fecha y Hora')
                                            ->dateTime('d/m/Y H:i'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Hito')
                                            ->badge()
                                            ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::shortLabel($state))
                                            ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state)),

                                        Infolists\Components\TextEntry::make('location')
                                            ->label('Ubicación')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Detalle')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function syncSelectedPackagesMetrics(mixed $selectedIds, Get $get, Set $set): void
    {
        $ids = is_array($selectedIds)
            ? array_values(array_filter(array_map('intval', $selectedIds), static fn (int $id): bool => $id > 0))
            : [];

        if ($ids === []) {
            $set('boxes_count', 0);
            $set('billable_weight_lb', '0.00');
            $set('declared_value_usd', '0.00');
            static::recalculateFormTotals($get, $set);

            return;
        }

        $clientId = $get('user_id');
        $packages = Package::query()
            ->whereIn('id', $ids)
            ->when(filled($clientId), static fn (Builder $query): Builder => $query->where('user_id', (int) $clientId))
            ->get();

        $totalWeight = round((float) $packages->sum(static fn (Package $package): float => $package->billableWeightLb()), 2);
        $totalDeclared = round((float) $packages->sum(static fn (Package $package): float => (float) ($package->declared_value_usd ?? 0)), 2);

        $set('boxes_count', $packages->count());
        $set('billable_weight_lb', number_format($totalWeight, 2, '.', ''));
        $set('declared_value_usd', number_format($totalDeclared, 2, '.', ''));

        static::recalculateFormTotals($get, $set);
    }

    public static function recalculateFormTotals(Get $get, Set $set): void
    {
        $boxes = max(1, (int) ($get('boxes_count') ?: 1));
        $calculation = app(LiquidationCalculatorService::class)->calculate(
            boxesCount: $boxes,
            totalWeightLb: (float) ($get('billable_weight_lb') ?: 0),
            ratePerLbUsd: (float) ($get('rate_per_lb_usd') ?: 0),
            insuranceUsd: (float) ($get('insurance_usd') ?: 0),
            repackUsd: (float) ($get('repack_usd') ?: 0),
            reshippingUsd: (float) ($get('reshipping_usd') ?: 0),
            trmCop: (float) ($get('exchange_rate_cop') ?: 0),
        );

        $set('freight_usd', number_format($calculation->freightUsd, 2, '.', ''));
        $set('total_usd', number_format($calculation->totalUsd, 2, '.', ''));
        $set('total_cop', number_format($calculation->totalCop, 0, ',', '.'));
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsolidations::route('/'),
            'create' => Pages\CreateConsolidation::route('/create'),
            'view' => Pages\ViewConsolidation::route('/{record}'),
        ];
    }
}
