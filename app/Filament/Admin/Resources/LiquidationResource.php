<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\LiquidationStatus;
use App\Enums\PaymentStatus;
use App\Filament\Admin\Resources\LiquidationResource\Pages;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\Liquidation;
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

class LiquidationResource extends Resource
{
    protected static ?string $model = Liquidation::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Liquidaciones';

    protected static ?string $modelLabel = 'Liquidación';

    protected static ?string $pluralModelLabel = 'Liquidaciones';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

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
        return false;
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof Liquidation
            && $record->status !== LiquidationStatus::Anulada;
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->isAdmin()
            && $record instanceof Liquidation
            && $record->payment_status !== PaymentStatus::Pagado;
    }

    public static function getNavigationBadge(): ?string
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();
        $count = Liquidation::query()
            ->forWarehouse($warehouseId)
            ->pendingPayment()
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return parent::getEloquentQuery()
            ->with(['user', 'consolidation.packages', 'liquidatedBy'])
            ->forWarehouse($warehouseId);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['user', 'consolidation']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'code',
            'payment_reference',
            'consolidation.code',
            'user.name',
            'user.locker_code',
        ];
    }

    /**
     * @param  Liquidation  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Consolidación' => $record->consolidation?->code ?? '—',
            'Cliente' => $record->user !== null ? "{$record->user->locker_code} · {$record->user->name}" : '—',
            'Total' => sprintf('USD $%s · %s', number_format((float) $record->total_usd, 2), AdminStatusBadge::paymentShortLabel($record->payment_status)),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Tabs::make('liquidacion_tabs')
                    ->columnSpanFull()
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Cálculo USD y TRM')
                            ->icon('heroicon-o-calculator')
                            ->schema([
                                Forms\Components\Section::make('Desglose de Peso y Cargos en Dólares (USD)')
                                    ->description('Modifica peso, tarifa, seguro, reempaque, reexpedición o TRM para recalcular y congelar los nuevos montos.')
                                    ->icon('heroicon-o-banknotes')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\TextInput::make('code')
                                                    ->label('Código Liquidación')
                                                    ->disabled()
                                                    ->dehydrated(false)
                                                    ->prefixIcon('heroicon-o-hashtag'),

                                                Forms\Components\TextInput::make('boxes_count')
                                                    ->label('#CAJAS')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(1)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('billable_weight_lb')
                                                    ->label('PESO Facturable (lb)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0.01)
                                                    ->step('0.01')
                                                    ->suffix('lb')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('rate_per_lb_usd')
                                                    ->label('Tarifa por Libra (USD)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->prefix('$')
                                                    ->suffix('USD/lb')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('insurance_usd')
                                                    ->label('Seguro (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('repack_usd')
                                                    ->label('Reempaque (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('reshipping_usd')
                                                    ->label('Reexpedición (USD)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->step('0.01')
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set)),

                                                Forms\Components\TextInput::make('exchange_rate_cop')
                                                    ->label('TRM Aplicada (COP)')
                                                    ->numeric()
                                                    ->required()
                                                    ->minValue(1)
                                                    ->step('0.01')
                                                    ->prefix('$')
                                                    ->suffix('COP')
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(static fn (Get $get, Set $set) => static::recalculateFormTotals($get, $set))
                                                    ->helperText('TRM congelada para conversión a pesos colombianos.'),

                                                Forms\Components\TextInput::make('freight_usd')
                                                    ->label('Flete Base (USD)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->prefix('$')
                                                    ->suffix('USD')
                                                    ->helperText('PESO × Tarifa por Libra.'),
                                            ]),

                                        Forms\Components\Grid::make(2)
                                            ->schema([
                                                Forms\Components\TextInput::make('total_usd')
                                                    ->label('Total Congelado (USD)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->prefix('$')
                                                    ->suffix('USD'),

                                                Forms\Components\TextInput::make('total_cop')
                                                    ->label('Total Congelado (COP)')
                                                    ->readOnly()
                                                    ->dehydrated(false)
                                                    ->prefix('$')
                                                    ->suffix('COP')
                                                    ->formatStateUsing(static fn (mixed $state): string => number_format((float) ($state ?? 0), 0, ',', '.'))
                                                    ->helperText('Redondeado al peso colombiano entero.'),
                                            ]),
                                    ]),
                            ]),

                        Forms\Components\Tabs\Tab::make('Pago y Contenido')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Forms\Components\Section::make('Estado del Pago y Soporte')
                                    ->icon('heroicon-o-credit-card')
                                    ->schema([
                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\Select::make('payment_status')
                                                    ->label('Estado de Pago')
                                                    ->options(PaymentStatus::options())
                                                    ->required()
                                                    ->native(false)
                                                    ->live()
                                                    ->prefixIcon('heroicon-o-credit-card'),

                                                Forms\Components\TextInput::make('payment_method')
                                                    ->label('Método de Pago')
                                                    ->maxLength(60)
                                                    ->placeholder('Ej: Bancolombia, Nequi, Tarjeta, Efectivo')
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
                                                    ->label('Descripción del Contenido')
                                                    ->rows(3)
                                                    ->maxLength(2000)
                                                    ->placeholder('Detalle comercial del contenido liquidado'),

                                                Forms\Components\Textarea::make('notes')
                                                    ->label('Notas de Liquidación / Auditoría')
                                                    ->rows(3)
                                                    ->maxLength(2000)
                                                    ->placeholder('Observaciones sobre descuentos, exoneración o pagos'),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('Factura / Liquidación')
                    ->description(static function (Liquidation $record): string {
                        $guidesCount = (int) ($record->calculation_snapshot['guides_count'] ?? $record->boxes_count);
                        $weight = number_format((float) $record->billable_weight_lb, 2, '.', ',');

                        return "{$guidesCount} guía(s) · {$weight} lb";
                    })
                    ->searchable(['code', 'payment_reference'])
                    ->sortable()
                    ->copyable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.locker_code')
                    ->label('Casillero / Cliente')
                    ->badge()
                    ->color('blue')
                    ->description(static fn (Liquidation $record): string => $record->user?->name ?? '—')
                    ->searchable(['user.locker_code', 'user.name'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('total_usd')
                    ->label('Total USD / COP')
                    ->formatStateUsing(static fn (mixed $state): string => 'USD $' . number_format((float) $state, 2, '.', ','))
                    ->description(static fn (Liquidation $record): string => sprintf(
                        'COP $%s · TRM $%s',
                        number_format((float) ($record->total_cop ?? 0), 0, ',', '.'),
                        number_format((float) ($record->exchange_rate_cop ?? 0), 0, ',', '.'),
                    ))
                    ->sortable(),

                Tables\Columns\TextColumn::make('payment_status')
                    ->label('Pago')
                    ->badge()
                    ->formatStateUsing(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentShortLabel($state))
                    ->color(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentColor($state))
                    ->icon(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentIcon($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('frozen_at')
                    ->label('Congelada')
                    ->dateTime('d/m/y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('payment_status')
                    ->label('Estado de Pago')
                    ->options(AdminStatusBadge::paymentFilterOptions()),
            ])
            ->actions([
                static::makeManagePaymentAction(),

                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver auditoría de liquidación'),

                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Recalcular / editar liquidación'),

                static::makeCleanupLiquidationAction(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('cleanup_selected_liquidations')
                    ->label('Limpiar / Revertir Facturas')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->modalHeading('Limpiar / Revertir Facturas Seleccionadas')
                    ->modalDescription('Se eliminarán las facturas seleccionadas (y sus consolidaciones vinculadas). Las facturas ya marcadas como Pagadas están protegidas.')
                    ->modalSubmitActionLabel('Confirmar limpieza')
                    ->form(static::cleanupModeFormSchema())
                    ->action(static function (Collection $records, array $data, Tables\Actions\BulkAction $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            Notification::make()->title('Sesión no válida')->danger()->send();
                            $action->halt();

                            return;
                        }

                        try {
                            $deletePackages = ($data['cleanup_mode'] ?? 'release_packages') === 'delete_packages';
                            $summary = app(LogisticsCleanupService::class)->cleanLiquidations(
                                liquidationIds: $records->pluck('id')->all(),
                                operator: $operator,
                                deletePackages: $deletePackages,
                            );

                            static::sendCleanupNotification($summary);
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
            ->emptyStateIcon('heroicon-o-banknotes')
            ->emptyStateHeading('No hay liquidaciones registradas')
            ->emptyStateDescription('Las liquidaciones se generan automáticamente al consolidar paquetes En Bodega con cálculo congelado en USD y COP.')
            ->emptyStateActions([
                Tables\Actions\Action::make('create_consolidation')
                    ->label('Ir a Crear Consolidación')
                    ->icon('heroicon-o-squares-plus')
                    ->color('primary')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->ownGuidesEnabled())
                    ->url(ConsolidationResource::getUrl('create')),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Auditoría Financiera Congelada')
                    ->description('Montos y TRM históricos congelados al momento de liquidar.')
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('code')
                                    ->label('Código Liquidación')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('consolidation.code')
                                    ->label('Consolidación')
                                    ->badge()
                                    ->color('indigo')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('user.locker_code')
                                    ->label('Casillero')
                                    ->badge()
                                    ->color('blue'),

                                Infolists\Components\TextEntry::make('user.name')
                                    ->label('Cliente'),

                                Infolists\Components\TextEntry::make('boxes_count')
                                    ->label('#CAJAS')
                                    ->suffix(' caja(s)'),

                                Infolists\Components\TextEntry::make('billable_weight_lb')
                                    ->label('PESO Facturable')
                                    ->suffix(' lb'),

                                Infolists\Components\TextEntry::make('rate_per_lb_usd')
                                    ->label('Tarifa / lb')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('freight_usd')
                                    ->label('Flete Base')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('insurance_usd')
                                    ->label('Seguro')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('repack_usd')
                                    ->label('Reempaque')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('reshipping_usd')
                                    ->label('Reexpedición')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('exchange_rate_cop')
                                    ->label('TRM Congelada')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 2, ',', '.') . ' COP'),

                                Infolists\Components\TextEntry::make('total_usd')
                                    ->label('Total USD')
                                    ->money('USD')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('total_cop')
                                    ->label('Total COP (Entero)')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 0, ',', '.') . ' COP')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('frozen_at')
                                    ->label('Congelada el')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('liquidatedBy.name')
                                    ->label('Liquidado por')
                                    ->placeholder('—'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Estado de Pago y Descripción de Contenido')
                    ->icon('heroicon-o-credit-card')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('payment_status')
                                    ->label('Estado de Pago')
                                    ->badge()
                                    ->formatStateUsing(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentLabel($state))
                                    ->color(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentColor($state))
                                    ->icon(static fn (PaymentStatus|string|null $state): string => AdminStatusBadge::paymentIcon($state)),

                                Infolists\Components\TextEntry::make('payment_method')
                                    ->label('Método de Pago')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('payment_reference')
                                    ->label('Referencia')
                                    ->placeholder('—')
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('paid_at')
                                    ->label('Fecha de Pago')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('Pendiente'),

                                Infolists\Components\TextEntry::make('content_description')
                                    ->label('Descripción de Contenido')
                                    ->placeholder('Sin descripción')
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('notes')
                                    ->label('Notas')
                                    ->placeholder('Sin notas')
                                    ->columnSpan(2),
                            ]),
                    ]),

                Infolists\Components\Section::make('Guías / Paquetes Incluidos en la Factura')
                    ->icon('heroicon-o-cube')
                    ->visible(static fn (Liquidation $record): bool => ($record->consolidation?->packages?->isNotEmpty()) ?? false)
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('consolidation.packages')
                            ->label('')
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('warehouse_code')
                                            ->label('Código Bodega')
                                            ->badge()
                                            ->color('blue'),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Guía / Tracking')
                                            ->copyable()
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('weight_lb')
                                            ->label('Peso')
                                            ->suffix(' lb'),

                                        Infolists\Components\TextEntry::make('received_at')
                                            ->label('Recibido')
                                            ->dateTime('d/m/Y H:i')
                                            ->placeholder('—'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function makeManagePaymentAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('manage_payment')
            ->label('Pago')
            ->icon('heroicon-o-credit-card')
            ->color('success')
            ->button()
            ->size('xs')
            ->visible(static fn (Liquidation $record): bool => $record->status !== LiquidationStatus::Anulada)
            ->modalHeading(static fn (Liquidation $record): string => "Gestionar Pago · {$record->code}")
            ->modalDescription(static fn (Liquidation $record): string => sprintf(
                'Total a pagar: USD $%s / COP $%s',
                number_format((float) $record->total_usd, 2, '.', ','),
                number_format((float) ($record->total_cop ?? 0), 0, ',', '.'),
            ))
            ->fillForm(static fn (Liquidation $record): array => [
                'payment_status' => $record->payment_status?->value ?? PaymentStatus::Pendiente->value,
                'payment_method' => $record->payment_method,
                'payment_reference' => $record->payment_reference,
                'notes' => $record->notes,
            ])
            ->form([
                Forms\Components\Select::make('payment_status')
                    ->label('Estado de Pago')
                    ->options(PaymentStatus::options())
                    ->required()
                    ->native(false)
                    ->live(),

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

                Forms\Components\Textarea::make('notes')
                    ->label('Notas')
                    ->rows(2)
                    ->maxLength(2000),
            ])
            ->action(static function (Liquidation $record, array $data, Tables\Actions\Action $action): void {
                $operator = auth()->user();

                if (! $operator instanceof User) {
                    Notification::make()
                        ->title('Sesión no válida')
                        ->danger()
                        ->send();

                    $action->halt();

                    return;
                }

                try {
                    $updated = app(LiquidationCalculatorService::class)->updatePaymentStatus(
                        liquidation: $record,
                        paymentStatus: PaymentStatus::from((string) $data['payment_status']),
                        operator: $operator,
                        paymentMethod: isset($data['payment_method']) ? (string) $data['payment_method'] : null,
                        paymentReference: isset($data['payment_reference']) ? (string) $data['payment_reference'] : null,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );

                    Notification::make()
                        ->title("Pago actualizado · {$updated->code}")
                        ->body('Nuevo estado: ' . ($updated->payment_status?->label() ?? 'Actualizado'))
                        ->icon('heroicon-o-check-circle')
                        ->success()
                        ->send();
                } catch (ValidationException|AuthorizationException $exception) {
                    $message = $exception instanceof ValidationException
                        ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        : $exception->getMessage();

                    Notification::make()
                        ->title('Error al actualizar pago')
                        ->body($message)
                        ->danger()
                        ->send();

                    $action->halt();
                }
            });
    }

    /**
     * @return list<Forms\Components\Component>
     */
    public static function cleanupModeFormSchema(string $default = 'release_packages'): array
    {
        return [
            Forms\Components\Radio::make('cleanup_mode')
                ->label('¿Qué deseas hacer con las guías (paquetes) incluidas?')
                ->options([
                    'release_packages' => 'Conservar guías en "En Bodega" (recomendado para volver a consolidarlas en una sola factura por cliente)',
                    'delete_packages' => 'Eliminar también las guías/paquetes (útil para borrar pruebas o volver a importar el Excel desde cero)',
                ])
                ->default($default)
                ->required(),
        ];
    }

    /**
     * @param  array{
     *     liquidations_deleted: int,
     *     consolidations_deleted: int,
     *     shipments_deleted?: int,
     *     packages_released: int,
     *     packages_deleted: int
     * }  $summary
     */
    public static function sendCleanupNotification(array $summary): void
    {
        $packagesDetail = $summary['packages_deleted'] > 0
            ? "{$summary['packages_deleted']} guía(s) eliminada(s) por completo"
            : "{$summary['packages_released']} guía(s) devuelta(s) a En Bodega";

        $shipmentsDeleted = (int) ($summary['shipments_deleted'] ?? 0);
        $shipmentsDetail = $shipmentsDeleted > 0
            ? " · {$shipmentsDeleted} despacho(s) revertido(s)"
            : '';

        Notification::make()
            ->title("Limpieza completada ({$summary['liquidations_deleted']} factura(s))")
            ->body("{$summary['consolidations_deleted']} consolidación(es) limpiada(s){$shipmentsDetail} · {$packagesDetail}.")
            ->icon('heroicon-o-check-circle')
            ->success()
            ->duration(7000)
            ->send();
    }

    public static function makeCleanupLiquidationAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cleanup_liquidation')
            ->icon('heroicon-o-trash')
            ->iconButton()
            ->color('danger')
            ->tooltip('Limpiar / revertir factura')
            ->visible(static fn (Liquidation $record): bool => $record->payment_status !== PaymentStatus::Pagado)
            ->modalHeading(static fn (Liquidation $record): string => "Limpiar / Revertir Factura · {$record->code}")
            ->modalDescription('Esta acción eliminará la factura y su consolidación asociada dentro de una transacción segura.')
            ->modalSubmitActionLabel('Confirmar limpieza')
            ->form(static::cleanupModeFormSchema())
            ->action(static function (Liquidation $record, array $data, Tables\Actions\Action $action): void {
                $operator = auth()->user();

                if (! $operator instanceof User) {
                    Notification::make()->title('Sesión no válida')->danger()->send();
                    $action->halt();

                    return;
                }

                try {
                    $deletePackages = ($data['cleanup_mode'] ?? 'release_packages') === 'delete_packages';
                    $summary = app(LogisticsCleanupService::class)->cleanLiquidations(
                        liquidationIds: [(int) $record->getKey()],
                        operator: $operator,
                        deletePackages: $deletePackages,
                    );

                    static::sendCleanupNotification($summary);
                } catch (ValidationException|AuthorizationException $exception) {
                    $message = $exception instanceof ValidationException
                        ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        : $exception->getMessage();

                    Notification::make()
                        ->title('No se pudo limpiar la factura')
                        ->body($message)
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();
                }
            });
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
            'index' => Pages\ListLiquidations::route('/'),
            'view' => Pages\ViewLiquidation::route('/{record}'),
            'edit' => Pages\EditLiquidation::route('/{record}/edit'),
        ];
    }
}
