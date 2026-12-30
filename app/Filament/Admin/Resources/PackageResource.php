<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Actions\Packages\AssignUnassociatedPackageAction;
use App\Enums\Carrier;
use App\Enums\LogisticsStatus;
use App\Filament\Admin\Pages\ScanPackagePage;
use App\Filament\Admin\Resources\PackageResource\Pages;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\LogisticsCleanupService;
use App\Services\OperationalSettingsService;
use Filament\Actions\Action as PageAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Operación Bodega';

    protected static ?string $navigationLabel = 'Paquetes en Bodega';

    protected static ?string $modelLabel = 'Paquete';

    protected static ?string $pluralModelLabel = 'Paquetes en Bodega';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'warehouse_code';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega())
            && app(OperationalSettingsService::class)->warehouseScannerEnabled();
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
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();
        $count = Package::query()->forWarehouse($warehouseId)->unassociated()->count();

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
            ->with(['user', 'prealert', 'receivedBy', 'warehouse'])
            ->forWarehouse($warehouseId);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['user', 'prealert']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'warehouse_code',
            'tracking_number',
            'secondary_tracking_number',
            'locker_code_received',
            'user.locker_code',
            'user.name',
        ];
    }

    /**
     * @param  Package  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Tracking' => $record->tracking_number,
            'Casillero' => $record->user?->locker_code ?? ($record->locker_code_received ?? 'Sin asociar'),
            'Cliente' => $record->user?->name ?? 'Por Asociar',
            'Estado' => AdminStatusBadge::shortLabel($record->status),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identificación y Tracking en Bodega')
                    ->description('Datos de ingreso generados en recepción y referencias de rastreo.')
                    ->icon('heroicon-o-qr-code')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('warehouse_code')
                                    ->label('Código Bodega')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->prefixIcon('heroicon-o-hashtag'),

                                Forms\Components\TextInput::make('tracking_number')
                                    ->label('Tracking Principal')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->prefixIcon('heroicon-o-qr-code'),

                                Forms\Components\TextInput::make('secondary_tracking_number')
                                    ->label('Tracking Secundario / Reetiquetado')
                                    ->maxLength(100)
                                    ->prefixIcon('heroicon-o-arrow-path')
                                    ->placeholder('Opcional si fue reetiquetado')
                                    ->helperText('Guía secundaria o reetiqueta asignada por transportadora.'),

                                Forms\Components\Select::make('carrier')
                                    ->label('Transportadora')
                                    ->options(Carrier::options())
                                    ->searchable()
                                    ->native(false)
                                    ->prefixIcon('heroicon-o-truck'),

                                Forms\Components\TextInput::make('locker_code_received')
                                    ->label('Casillero en Etiqueta Física')
                                    ->maxLength(30)
                                    ->prefixIcon('heroicon-o-identification')
                                    ->placeholder('Ej: IZP-0001'),

                                Forms\Components\TextInput::make('declared_value_usd')
                                    ->label('Valor Declarado (USD)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step('0.01')
                                    ->prefix('$')
                                    ->suffix('USD'),
                            ]),
                    ]),

                Forms\Components\Section::make('Pesaje, Dimensiones y Observaciones')
                    ->description('Registra peso en báscula y dimensiones en pulgadas para calcular peso volumétrico.')
                    ->icon('heroicon-o-scale')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('weight_lb')
                                    ->label('Peso Real (lb)')
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->step('0.01')
                                    ->suffix('lb')
                                    ->placeholder('Ej: 4.50'),

                                Forms\Components\TextInput::make('length_in')
                                    ->label('Largo (in)')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->step('0.01')
                                    ->suffix('in'),

                                Forms\Components\TextInput::make('width_in')
                                    ->label('Ancho (in)')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->step('0.01')
                                    ->suffix('in'),

                                Forms\Components\TextInput::make('height_in')
                                    ->label('Alto (in)')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->step('0.01')
                                    ->suffix('in'),

                                Forms\Components\TextInput::make('volumetric_weight_lb')
                                    ->label('Peso Volumétrico (lb)')
                                    ->numeric()
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->suffix('lb')
                                    ->helperText('Se recalcula automáticamente al guardar las 3 dimensiones.'),

                                Forms\Components\Toggle::make('is_reshipment')
                                    ->label('Marcado como Reenvío')
                                    ->inline(false),
                            ]),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Textarea::make('description')
                                    ->label('Descripción del Contenido')
                                    ->rows(3)
                                    ->maxLength(1000)
                                    ->placeholder('Contenido verificado en inspección física'),

                                Forms\Components\Textarea::make('warehouse_notes')
                                    ->label('Notas Internas de Bodega')
                                    ->rows(3)
                                    ->maxLength(2000)
                                    ->placeholder('Novedades de empaque, daño externo, fotografías, etc.'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('warehouse_code')
                    ->label('Bodega / Tracking')
                    ->formatStateUsing(static fn (string $state, Package $record): string => filled($record->carrier)
                        ? "{$state} · {$record->carrier}"
                        : $state)
                    ->description(static function (Package $record): string {
                        $tracking = Str::limit($record->tracking_number, 28);

                        return filled($record->secondary_tracking_number)
                            ? "{$tracking} · Sec."
                            : $tracking;
                    })
                    ->tooltip(static fn (Package $record): string => filled($record->secondary_tracking_number)
                        ? "Tracking: {$record->tracking_number} | Secundario: {$record->secondary_tracking_number}"
                        : "Tracking: {$record->tracking_number}")
                    ->searchable(['warehouse_code', 'tracking_number', 'secondary_tracking_number', 'carrier'])
                    ->sortable()
                    ->copyable()
                    ->copyableState(static fn (Package $record): string => $record->tracking_number)
                    ->copyMessage('Tracking copiado al portapapeles')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.locker_code')
                    ->label('Casillero / Cliente')
                    ->placeholder('Sin asociar')
                    ->badge()
                    ->color(static fn (Package $record): string => $record->user !== null ? 'blue' : 'warning')
                    ->description(static function (Package $record): string {
                        if ($record->user !== null) {
                            return Str::limit($record->user->name, 22);
                        }

                        return filled($record->locker_code_received)
                            ? "Etiqueta: {$record->locker_code_received}"
                            : 'Pendiente';
                    })
                    ->searchable(['locker_code_received', 'user.locker_code', 'user.name'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('weight_lb')
                    ->label('Peso')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? "{$state} lb" : '—')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::shortLabel($state))
                    ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state))
                    ->icon(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::icon($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('received_at')
                    ->label('Recibido')
                    ->dateTime('d/m/y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('received_at')
                    ->label('Fecha de Recepción')
                    ->form([
                        Forms\Components\DatePicker::make('received_from')
                            ->label('Recibido desde')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection(),
                        Forms\Components\DatePicker::make('received_until')
                            ->label('Recibido hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection(),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['received_from'] ?? null),
                                static fn (Builder $subQuery): Builder => $subQuery->whereDate('received_at', '>=', (string) $data['received_from']),
                            )
                            ->when(
                                filled($data['received_until'] ?? null),
                                static fn (Builder $subQuery): Builder => $subQuery->whereDate('received_at', '<=', (string) $data['received_until']),
                            );
                    })
                    ->indicateUsing(static function (array $data): array {
                        $indicators = [];

                        if (filled($data['received_from'] ?? null)) {
                            $indicators['received_from'] = 'Desde: ' . Carbon::parse((string) $data['received_from'])->format('d/m/Y');
                        }

                        if (filled($data['received_until'] ?? null)) {
                            $indicators['received_until'] = 'Hasta: ' . Carbon::parse((string) $data['received_until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),

                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado')
                    ->options(AdminStatusBadge::filterOptions()),

                Tables\Filters\SelectFilter::make('carrier')
                    ->label('Transportadora')
                    ->options(Carrier::options()),

                Tables\Filters\TernaryFilter::make('has_prealert')
                    ->label('Prealerta')
                    ->placeholder('Todos')
                    ->trueLabel('Con prealerta')
                    ->falseLabel('Sin prealerta')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->whereNotNull('prealert_id'),
                        false: static fn (Builder $query): Builder => $query->whereNull('prealert_id'),
                        blank: static fn (Builder $query): Builder => $query,
                    ),
            ])
            ->actions([
                static::makeTableAssignClientAction(),

                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver detalle y trazabilidad'),

                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar medidas y notas'),

                Tables\Actions\Action::make('delete_loose_package')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->color('danger')
                    ->tooltip('Eliminar paquete suelto')
                    ->visible(static fn (Package $record): bool => $record->consolidation_id === null && ! in_array($record->status, [
                        LogisticsStatus::Consolidado,
                        LogisticsStatus::Despachado,
                        LogisticsStatus::Entregado,
                    ], true))
                    ->requiresConfirmation()
                    ->modalHeading(static fn (Package $record): string => "Eliminar Paquete · {$record->warehouse_code}")
                    ->modalDescription('Se eliminará permanentemente este paquete liberando su número de guía/tracking. Si tenía prealerta, volverá a estado Prealertado.')
                    ->modalSubmitActionLabel('Sí, eliminar paquete')
                    ->action(static function (Package $record, Tables\Actions\Action $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            $action->halt();

                            return;
                        }

                        try {
                            $deleted = app(LogisticsCleanupService::class)->deleteLoosePackages(
                                packageIds: [(int) $record->getKey()],
                                operator: $operator,
                            );

                            Notification::make()
                                ->title("{$deleted} paquete eliminado correctamente")
                                ->success()
                                ->send();
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo eliminar el paquete')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('delete_selected_loose_packages')
                    ->label('Eliminar Paquetes Sueltos')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar Paquetes Sueltos Seleccionados')
                    ->modalDescription('Solo pueden eliminarse paquetes que aún no estén asociados a una factura o despacho internacional.')
                    ->modalSubmitActionLabel('Sí, eliminar seleccionados')
                    ->action(static function (Collection $records, Tables\Actions\BulkAction $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            $action->halt();

                            return;
                        }

                        try {
                            $deleted = app(LogisticsCleanupService::class)->deleteLoosePackages(
                                packageIds: $records->pluck('id')->all(),
                                operator: $operator,
                            );

                            Notification::make()
                                ->title("{$deleted} paquete(s) eliminado(s) correctamente")
                                ->success()
                                ->send();
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudieron eliminar los paquetes')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->emptyStateIcon('heroicon-o-qr-code')
            ->emptyStateHeading('No hay paquetes registrados en esta vista')
            ->emptyStateDescription('Escanea los códigos de barras o QR de los paquetes que llegan a bodega para ingresarlos automáticamente.')
            ->emptyStateActions([
                Tables\Actions\Action::make('go_to_scanner')
                    ->label('Ir al Escáner de Bodega')
                    ->icon('heroicon-o-qr-code')
                    ->color('primary')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->warehouseScannerEnabled())
                    ->url(ScanPackagePage::getUrl()),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Información de Recepción en Bodega')
                    ->icon('heroicon-o-cube')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('warehouse_code')
                                    ->label('Código Bodega')
                                    ->icon('heroicon-o-hashtag')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('tracking_number')
                                    ->label('Tracking Principal')
                                    ->icon('heroicon-o-qr-code')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado Actual')
                                    ->badge()
                                    ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::label($state))
                                    ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state))
                                    ->icon(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::icon($state)),

                                Infolists\Components\TextEntry::make('user.locker_code')
                                    ->label('Casillero Asignado')
                                    ->badge()
                                    ->color(static fn (Package $record): string => $record->user !== null ? 'blue' : 'warning')
                                    ->placeholder('Por Asociar'),

                                Infolists\Components\TextEntry::make('user.name')
                                    ->label('Cliente')
                                    ->placeholder('Sin cliente asociado')
                                    ->icon('heroicon-o-user'),

                                Infolists\Components\TextEntry::make('prealert.tracking_number')
                                    ->label('Prealerta Vinculada')
                                    ->placeholder('Sin prealerta')
                                    ->icon('heroicon-o-bell-alert'),

                                Infolists\Components\TextEntry::make('secondary_tracking_number')
                                    ->label('Tracking Secundario')
                                    ->placeholder('—')
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('carrier')
                                    ->label('Transportadora')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('received_at')
                                    ->label('Fecha de Recepción')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('—'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Pesaje, Valor y Notas')
                    ->icon('heroicon-o-scale')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('weight_lb')
                                    ->label('Peso Real')
                                    ->suffix(' lb')
                                    ->placeholder('Sin pesar'),

                                Infolists\Components\TextEntry::make('volumetric_weight_lb')
                                    ->label('Peso Volumétrico')
                                    ->suffix(' lb')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('declared_value_usd')
                                    ->label('Valor Declarado')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('receivedBy.name')
                                    ->label('Recibido por')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('description')
                                    ->label('Descripción')
                                    ->placeholder('Sin descripción')
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('warehouse_notes')
                                    ->label('Notas de Bodega')
                                    ->placeholder('Sin observaciones')
                                    ->columnSpan(2),
                            ]),
                    ]),

                Infolists\Components\Section::make('Historial Cronológico de Trazabilidad')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('timeline_events')
                            ->label('')
                            ->getStateUsing(static fn (Package $record) => $record->timelineEvents())
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('occurred_at')
                                            ->label('Fecha y Hora')
                                            ->dateTime('d/m/Y H:i')
                                            ->icon('heroicon-o-calendar'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Estado')
                                            ->badge()
                                            ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::label($state))
                                            ->color(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::color($state))
                                            ->icon(static fn (LogisticsStatus|string|null $state): string => AdminStatusBadge::icon($state)),

                                        Infolists\Components\TextEntry::make('location')
                                            ->label('Ubicación')
                                            ->placeholder('—')
                                            ->icon('heroicon-o-map-pin'),

                                        Infolists\Components\TextEntry::make('is_public')
                                            ->label('Visibilidad')
                                            ->badge()
                                            ->formatStateUsing(static fn (bool $state): string => $state ? 'Visible al cliente' : 'Uso interno')
                                            ->color(static fn (bool $state): string => $state ? 'blue' : 'gray'),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Detalle del Evento')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function makeTableAssignClientAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('assign_client')
            ->label('Asociar')
            ->tooltip('Asociar paquete a un cliente')
            ->icon('heroicon-o-user-plus')
            ->color('warning')
            ->button()
            ->size('xs')
            ->visible(static fn (Package $record): bool => $record->isUnassociated())
            ->modalHeading(static fn (Package $record): string => "Asociar Paquete {$record->warehouse_code}")
            ->modalDescription(static fn (Package $record): string => "Tracking: {$record->tracking_number}. Selecciona el cliente y opcionalmente vincula una prealerta activa.")
            ->modalSubmitActionLabel('Asociar y pasar a En Bodega')
            ->form(static::assignClientFormSchema())
            ->action(static function (Package $record, array $data, Tables\Actions\Action $action): void {
                static::handleAssignClient($record, $data, $action);
            });
    }

    public static function makeHeaderAssignClientAction(): PageAction
    {
        return PageAction::make('assign_client')
            ->label('Asociar cliente')
            ->icon('heroicon-o-user-plus')
            ->color('warning')
            ->visible(static fn (Package $record): bool => $record->isUnassociated())
            ->modalHeading(static fn (Package $record): string => "Asociar Paquete {$record->warehouse_code}")
            ->modalDescription(static fn (Package $record): string => "Tracking: {$record->tracking_number}. Selecciona el cliente y opcionalmente vincula una prealerta activa.")
            ->modalSubmitActionLabel('Asociar y pasar a En Bodega')
            ->form(static::assignClientFormSchema())
            ->action(static function (Package $record, array $data, PageAction $action): void {
                static::handleAssignClient($record, $data, $action);
            });
    }

    /**
     * @return list<Forms\Components\Component>
     */
    public static function assignClientFormSchema(): array
    {
        return [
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
                        ->whereNotNull('locker_code')
                        ->where(function (Builder $query) use ($term): void {
                            $query->where('locker_code', 'like', "%{$term}%")
                                ->orWhere('name', 'like', "%{$term}%")
                                ->orWhere('email', 'like', "%{$term}%");
                        })
                        ->orderBy('locker_code')
                        ->limit(25)
                        ->get()
                        ->mapWithKeys(static fn (User $client): array => [
                            $client->getKey() => "{$client->locker_code} · {$client->name} ({$client->email})",
                        ])
                        ->all();
                })
                ->getOptionLabelUsing(static function (mixed $value): ?string {
                    $client = User::query()->find($value);

                    return $client !== null
                        ? "{$client->locker_code} · {$client->name} ({$client->email})"
                        : null;
                })
                ->helperText('Solo se listan clientes activos con casillero asignado.'),

            Forms\Components\Select::make('prealert_id')
                ->label('Prealerta Activa del Cliente (Opcional)')
                ->searchable()
                ->nullable()
                ->placeholder('Sin prealerta (asociación directa al casillero)')
                ->options(static function (Get $get): array {
                    $clientId = $get('user_id');

                    if (blank($clientId)) {
                        return [];
                    }

                    return Prealert::query()
                        ->forUser((int) $clientId)
                        ->pending()
                        ->whereDoesntHave('package')
                        ->orderByDesc('created_at')
                        ->get()
                        ->mapWithKeys(static fn (Prealert $prealert): array => [
                            $prealert->getKey() => sprintf(
                                '%s · %s ($%s)',
                                $prealert->tracking_number,
                                $prealert->store_name ?? 'Sin tienda',
                                number_format((float) $prealert->declared_value_usd, 2, '.', ','),
                            ),
                        ])
                        ->all();
                })
                ->helperText('Si vinculas una prealerta, el paquete heredará su valor declarado y la prealerta pasará a En Bodega.'),

            Forms\Components\Textarea::make('warehouse_notes')
                ->label('Observación de Asociación (Opcional)')
                ->rows(2)
                ->maxLength(1000)
                ->placeholder('Ej: Etiqueta sin código de casillero; validado con factura del cliente.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleAssignClient(
        Package $record,
        array $data,
        Tables\Actions\Action|PageAction|null $action = null,
    ): void {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            Notification::make()
                ->title('Sesión no válida')
                ->danger()
                ->send();

            $action?->halt();

            return;
        }

        try {
            app(AssignUnassociatedPackageAction::class)->execute(
                package: $record,
                clientId: (int) $data['user_id'],
                operator: $operator,
                prealertId: filled($data['prealert_id'] ?? null) ? (int) $data['prealert_id'] : null,
                warehouseNotes: isset($data['warehouse_notes']) ? (string) $data['warehouse_notes'] : null,
                notify: true,
            );
        } catch (ValidationException $exception) {
            $firstError = collect($exception->errors())->flatten()->first()
                ?? 'No se pudo validar la asociación del paquete.';

            Notification::make()
                ->title('Validación de asociación')
                ->body((string) $firstError)
                ->icon('heroicon-o-exclamation-circle')
                ->danger()
                ->send();

            $action?->halt();
        } catch (AuthorizationException $exception) {
            Notification::make()
                ->title('Operación no autorizada')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $action?->halt();
        }
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPackages::route('/'),
            'view' => Pages\ViewPackage::route('/{record}'),
            'edit' => Pages\EditPackage::route('/{record}/edit'),
        ];
    }
}
