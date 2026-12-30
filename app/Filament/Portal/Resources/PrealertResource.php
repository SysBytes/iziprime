<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources;

use App\Enums\Carrier;
use App\Enums\LogisticsStatus;
use App\Filament\Portal\Resources\PrealertResource\Pages;
use App\Filament\Portal\Support\PortalStatusBadge;
use App\Models\Prealert;
use App\Models\ShipmentEvent;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PrealertResource extends Resource
{
    protected static ?string $model = Prealert::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Mi Casillero';

    protected static ?string $navigationLabel = 'Mis Prealertas';

    protected static ?string $modelLabel = 'Prealerta';

    protected static ?string $pluralModelLabel = 'Prealertas';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'tracking_number';

    public static function getEloquentQuery(): Builder
    {
        $userId = auth()->id();

        return parent::getEloquentQuery()
            ->with('user')
            ->when(
                $userId !== null,
                static fn (Builder $query): Builder => $query->forUser((int) $userId),
                static fn (Builder $query): Builder => $query->whereRaw('1 = 0'),
            );
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery();
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'tracking_number',
            'store_name',
            'carrier',
            'user.locker_code',
        ];
    }

    /**
     * @param  Prealert  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Tienda' => (string) ($record->store_name ?? '—'),
            'Transportadora' => (string) ($record->carrier ?? '—'),
            'Estado' => PortalStatusBadge::logisticsLabel($record->status),
        ];
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Prealert
            && auth()->id() !== null
            && (int) $record->user_id === (int) auth()->id();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canView($record)
            && $record instanceof Prealert
            && $record->isEditableByClient();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Información del Envío en EE. UU.')
                    ->description('Registra los datos exactos de despacho proporcionados por la tienda o comercio remitente.')
                    ->icon('heroicon-o-truck')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('tracking_number')
                                    ->label('Número de Tracking')
                                    ->required()
                                    ->minLength(4)
                                    ->maxLength(100)
                                    ->prefixIcon('heroicon-o-qr-code')
                                    ->placeholder('Ej: 1Z999AA10123456784')
                                    ->helperText('Ingresa el número de guía en EE. UU. sin espacios.')
                                    ->extraInputAttributes(['style' => 'text-transform: uppercase']),

                                Forms\Components\Select::make('carrier')
                                    ->label('Transportadora')
                                    ->options(Carrier::options())
                                    ->searchable()
                                    ->native(false)
                                    ->required()
                                    ->prefixIcon('heroicon-o-paper-airplane')
                                    ->placeholder('Selecciona transportadora')
                                    ->helperText('Empresa que entregará el paquete en nuestra bodega de Miami.'),

                                Forms\Components\TextInput::make('store_name')
                                    ->label('Empresa Remitente / Tienda')
                                    ->required()
                                    ->minLength(2)
                                    ->maxLength(120)
                                    ->prefixIcon('heroicon-o-building-storefront')
                                    ->placeholder('Ej: Amazon, Apple, eBay, Nike')
                                    ->helperText('Comercio o remitente donde realizaste la compra.'),
                            ]),
                    ]),

                Forms\Components\Section::make('Valor de Compra y Modalidad de Envío')
                    ->description('Indica el valor comercial pagado y si deseas agrupar este paquete con otras compras.')
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('declared_value_usd')
                                    ->label('Valor de Compra (USD)')
                                    ->numeric()
                                    ->required()
                                    ->minValue(0.01)
                                    ->maxValue(999999.99)
                                    ->step('0.01')
                                    ->prefix('$')
                                    ->suffix('USD')
                                    ->placeholder('Ej: 129.90')
                                    ->helperText('Valor total en dólares según factura de compra (base para seguro y aduana).'),

                                Forms\Components\Toggle::make('wish_to_consolidate')
                                    ->label('Deseo consolidar con otros paquetes')
                                    ->default(false)
                                    ->inline(false)
                                    ->onIcon('heroicon-m-squares-plus')
                                    ->offIcon('heroicon-m-paper-airplane')
                                    ->onColor('indigo')
                                    ->helperText('Actívalo para retener en bodega y agrupar varias compras en un solo envío a Colombia.'),
                            ]),
                    ]),

                Forms\Components\Section::make('Contenido y Observaciones')
                    ->description('Detalles opcionales para facilitar la inspección y manejo en bodega.')
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('item_description')
                                    ->label('Descripción Breve del Contenido')
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-shopping-bag')
                                    ->placeholder('Ej: Zapatos deportivos y camiseta')
                                    ->helperText('Resumen general de los artículos incluidos en este tracking.'),

                                Forms\Components\Textarea::make('notes')
                                    ->label('Observaciones para Bodega')
                                    ->rows(3)
                                    ->maxLength(2000)
                                    ->placeholder('Ej: Artículo frágil, por favor verificar estado del empaque.')
                                    ->helperText('Instrucciones especiales para recepción o reempaque en Miami.'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('tracking_number')
                    ->label('Tracking')
                    ->description(static fn (Prealert $record): string => trim(($record->store_name ?? '') . ' · ' . ($record->carrier ?? ''), ' ·'))
                    ->searchable(['tracking_number', 'store_name', 'carrier'])
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Tracking copiado al portapapeles')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('declared_value_usd')
                    ->label('Valor')
                    ->money('USD')
                    ->sortable(),

                Tables\Columns\IconColumn::make('wish_to_consolidate')
                    ->label('Consolidar')
                    ->boolean()
                    ->alignCenter()
                    ->trueIcon('heroicon-o-squares-plus')
                    ->falseIcon('heroicon-o-paper-airplane')
                    ->trueColor('indigo')
                    ->falseColor('gray')
                    ->tooltip(static fn (Prealert $record): string => $record->wish_to_consolidate
                        ? 'Solicita consolidar en bodega'
                        : 'Despacho individual directo'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsShortLabel($state))
                    ->color(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsColor($state))
                    ->icon(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsIcon($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado')
                    ->options(PortalStatusBadge::logisticsFilterOptions()),

                Tables\Filters\SelectFilter::make('carrier')
                    ->label('Transportadora')
                    ->options(Carrier::options()),

                Tables\Filters\TernaryFilter::make('wish_to_consolidate')
                    ->label('Modalidad')
                    ->placeholder('Todas')
                    ->trueLabel('Desea consolidar')
                    ->falseLabel('Despacho directo'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver detalle y trazabilidad'),

                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar prealerta')
                    ->visible(static fn (Prealert $record): bool => $record->isEditableByClient()),
            ])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-bell-alert')
            ->emptyStateHeading('Aún no has registrado prealertas')
            ->emptyStateDescription('Prealerta tus compras enviadas a tu casillero en Miami para agilizar su recepción, consolidación y despacho a Colombia.')
            ->emptyStateActions([
                Tables\Actions\CreateAction::make()
                    ->label('Crear prealerta')
                    ->icon('heroicon-o-plus'),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Resumen de la Prealerta')
                    ->icon('heroicon-o-bell-alert')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('tracking_number')
                                    ->label('Tracking EE. UU.')
                                    ->icon('heroicon-o-qr-code')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('carrier')
                                    ->label('Transportadora')
                                    ->badge()
                                    ->color('gray'),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado Actual')
                                    ->badge()
                                    ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsLabel($state))
                                    ->color(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsColor($state))
                                    ->icon(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsIcon($state)),

                                Infolists\Components\TextEntry::make('store_name')
                                    ->label('Empresa Remitente')
                                    ->icon('heroicon-o-building-storefront'),

                                Infolists\Components\TextEntry::make('declared_value_usd')
                                    ->label('Valor Declarado')
                                    ->money('USD'),

                                Infolists\Components\TextEntry::make('wish_to_consolidate')
                                    ->label('Preferencia de Consolidación')
                                    ->badge()
                                    ->formatStateUsing(static fn (bool $state): string => $state
                                        ? 'Consolidar con otros paquetes'
                                        : 'Despacho directo individual')
                                    ->color(static fn (bool $state): string => $state ? 'indigo' : 'gray'),

                                Infolists\Components\TextEntry::make('item_description')
                                    ->label('Contenido')
                                    ->placeholder('No especificado'),

                                Infolists\Components\TextEntry::make('notes')
                                    ->label('Observaciones')
                                    ->placeholder('Sin observaciones')
                                    ->columnSpan(2),
                            ]),
                    ]),

                Infolists\Components\Section::make('Historial Cronológico de Trazabilidad')
                    ->description('Eventos registrados desde la creación de tu prealerta hasta su entrega.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('timeline_events')
                            ->label('')
                            ->getStateUsing(static fn (Prealert $record) => $record->timelineEvents())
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
                                            ->formatStateUsing(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? PortalStatusBadge::shipmentLabel($shipmentMilestone)
                                                    : PortalStatusBadge::logisticsLabel($state);
                                            })
                                            ->color(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? PortalStatusBadge::shipmentColor($shipmentMilestone)
                                                    : PortalStatusBadge::logisticsColor($state);
                                            })
                                            ->icon(static function (LogisticsStatus|string|null $state, mixed $record): string {
                                                $shipmentMilestone = $record instanceof ShipmentEvent ? $record->milestoneShipmentStatus() : null;

                                                return $shipmentMilestone !== null
                                                    ? PortalStatusBadge::shipmentIcon($shipmentMilestone)
                                                    : PortalStatusBadge::logisticsIcon($state);
                                            }),

                                        Infolists\Components\TextEntry::make('location')
                                            ->label('Ubicación')
                                            ->placeholder('—')
                                            ->icon('heroicon-o-map-pin'),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Tracking Asociado')
                                            ->placeholder('—')
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Detalle del Evento')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPrealerts::route('/'),
            'create' => Pages\CreatePrealert::route('/create'),
            'view' => Pages\ViewPrealert::route('/{record}'),
            'edit' => Pages\EditPrealert::route('/{record}/edit'),
        ];
    }
}
