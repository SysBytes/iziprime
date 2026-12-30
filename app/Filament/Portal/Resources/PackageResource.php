<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources;

use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Portal\Resources\PackageResource\Pages;
use App\Filament\Portal\Support\PortalStatusBadge;
use App\Models\Package;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static ?string $slug = 'packages';

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Mi Casillero';

    protected static ?string $navigationLabel = 'Mis Guías y Paquetes';

    protected static ?string $modelLabel = 'Guía / Paquete';

    protected static ?string $pluralModelLabel = 'Mis Guías y Paquetes';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'tracking_number';

    public static function getEloquentQuery(): Builder
    {
        $userId = auth()->id();

        return parent::getEloquentQuery()
            ->with(['user', 'consolidation.latestLiquidation', 'consolidation.shipments', 'shipments', 'prealert'])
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
            'secondary_tracking_number',
            'warehouse_code',
            'locker_code_received',
            'user.locker_code',
            'consolidation.code',
        ];
    }

    /**
     * @param  Package  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Código Bodega' => $record->warehouse_code,
            'Casillero' => $record->user?->locker_code ?? ($record->locker_code_received ?? '—'),
            'Estado' => PortalStatusBadge::logisticsLabel($record->status),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Package
            && auth()->id() !== null
            && (int) $record->user_id === (int) auth()->id();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('tracking_number')
                    ->label('Número de Guía')
                    ->description(static fn (Package $record): string => filled($record->carrier) ? $record->carrier : 'IZIPrime Logistics')
                    ->searchable(['tracking_number', 'secondary_tracking_number', 'warehouse_code', 'locker_code_received'])
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Guía copiada al portapapeles')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('weight_lb')
                    ->label('Peso / Ingreso')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? "{$state} lb" : 'En pesaje')
                    ->description(static fn (Package $record): ?string => $record->received_at?->format('d/m/y H:i'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('billing_invoice')
                    ->label('Factura')
                    ->state(static fn (Package $record): ?string => $record->consolidation?->latestLiquidation?->code)
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-m-document-text')
                    ->placeholder('Pendiente')
                    ->description(static function (Package $record): ?string {
                        $liq = $record->consolidation?->latestLiquidation;
                        if ($liq === null) {
                            return null;
                        }

                        return sprintf(
                            'USD $%s · %s',
                            number_format((float) $liq->total_usd, 2, '.', ','),
                            $liq->payment_status instanceof PaymentStatus ? $liq->payment_status->label() : 'Pendiente',
                        );
                    }),

                Tables\Columns\TextColumn::make('tracking_status')
                    ->label('Estado de Seguimiento')
                    ->state(static function (Package $record): string {
                        $shipment = static::resolveLinkedShipment($record);

                        return $shipment !== null
                            ? PortalStatusBadge::shipmentShortLabel($shipment->status)
                            : PortalStatusBadge::logisticsShortLabel($record->status);
                    })
                    ->badge()
                    ->color(static function (Package $record): string {
                        $shipment = static::resolveLinkedShipment($record);

                        return $shipment !== null
                            ? PortalStatusBadge::shipmentColor($shipment->status)
                            : PortalStatusBadge::logisticsColor($record->status);
                    })
                    ->icon(static function (Package $record): string {
                        $shipment = static::resolveLinkedShipment($record);

                        return $shipment !== null
                            ? PortalStatusBadge::shipmentIcon($shipment->status)
                            : PortalStatusBadge::logisticsIcon($record->status);
                    })
                    ->url(static function (Package $record): ?string {
                        $shipment = static::resolveLinkedShipment($record);

                        return $shipment !== null
                            ? ShipmentResource::getUrl('view', ['record' => $shipment])
                            : null;
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado Logístico')
                    ->options([
                        LogisticsStatus::EnBodega->value => LogisticsStatus::EnBodega->label(),
                        LogisticsStatus::Consolidado->value => LogisticsStatus::Consolidado->label(),
                        LogisticsStatus::Despachado->value => LogisticsStatus::Despachado->label(),
                        LogisticsStatus::Entregado->value => LogisticsStatus::Entregado->label(),
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-clock')
                    ->iconButton()
                    ->tooltip('Ver historial y guía hacia Colombia'),
            ])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-cube')
            ->emptyStateHeading('Aún no tienes guías recibidas en tu casillero')
            ->emptyStateDescription('Envía tus compras a tu dirección de casillero en EE. UU. y prealértalas para hacer seguimiento desde su llegada hasta la entrega en Colombia.')
            ->emptyStateActions([
                Tables\Actions\Action::make('create_prealert')
                    ->label('Prealertar Compra')
                    ->icon('heroicon-o-bell-alert')
                    ->color('primary')
                    ->url(PrealertResource::getUrl('create')),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Detalle de tu Guía en Bodega EE. UU.')
                    ->icon('heroicon-o-cube')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('tracking_number')
                                    ->label('Guía / Tracking Origen')
                                    ->icon('heroicon-o-qr-code')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('warehouse_code')
                                    ->label('Código Interno Bodega')
                                    ->copyable(),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado Actual')
                                    ->badge()
                                    ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsLabel($state))
                                    ->color(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsColor($state))
                                    ->icon(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsIcon($state)),

                                Infolists\Components\TextEntry::make('weight_lb')
                                    ->label('Peso Registrado')
                                    ->suffix(' lb')
                                    ->placeholder('En pesaje'),

                                Infolists\Components\TextEntry::make('carrier')
                                    ->label('Transportadora Origen')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('received_at')
                                    ->label('Recibido en Bodega')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('consolidation_liquidation')
                                    ->label('Factura (Agrupación de Cobro)')
                                    ->state(static function (Package $record): string {
                                        $liq = $record->consolidation?->latestLiquidation;
                                        if ($liq === null) {
                                            return 'Pendiente de liquidar';
                                        }

                                        $payLabel = $liq->payment_status instanceof PaymentStatus
                                            ? $liq->payment_status->label()
                                            : 'Pendiente';

                                        return sprintf(
                                            '%s · USD $%s / COP $%s (%s)',
                                            $liq->code,
                                            number_format((float) $liq->total_usd, 2, '.', ','),
                                            number_format((float) ($liq->total_cop ?? 0), 0, ',', '.'),
                                            $payLabel,
                                        );
                                    })
                                    ->columnSpanFull(),
                            ]),
                    ]),

                Infolists\Components\Section::make('Seguimiento del Envío a Colombia')
                    ->description('Estado independiente de esta guía y datos de entrega en Colombia.')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(static fn (Package $record): bool => static::resolveLinkedShipment($record) !== null)
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('dispatch_tracking')
                                    ->label('Guía de Seguimiento')
                                    ->state(static fn (Package $record): string => static::resolveLinkedShipment($record)?->tracking_number ?? '—')
                                    ->icon('heroicon-o-globe-americas')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('dispatch_carrier')
                                    ->label('Transportadora Internacional')
                                    ->state(static fn (Package $record): string => static::resolveLinkedShipment($record)?->carrier ?? 'IZIPrime Air Cargo'),

                                Infolists\Components\TextEntry::make('dispatch_status')
                                    ->label('Estado del Envío a Colombia')
                                    ->state(static fn (Package $record): ?ShipmentStatus => static::resolveLinkedShipment($record)?->status)
                                    ->badge()
                                    ->formatStateUsing(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentLabel($state))
                                    ->color(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentColor($state))
                                    ->icon(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentIcon($state)),

                                Infolists\Components\TextEntry::make('dispatch_secondary')
                                    ->label('Guía Nacional / Última Milla')
                                    ->state(static function (Package $record): string {
                                        $shipment = static::resolveLinkedShipment($record);
                                        if ($shipment === null || blank($shipment->secondary_tracking_number)) {
                                            return 'Se asigna al ingresar a reparto nacional';
                                        }

                                        return filled($shipment->secondary_carrier)
                                            ? "{$shipment->secondary_tracking_number} ({$shipment->secondary_carrier})"
                                            : $shipment->secondary_tracking_number;
                                    }),

                                Infolists\Components\TextEntry::make('dispatch_destination')
                                    ->label('Destino en Colombia')
                                    ->state(static fn (Package $record): string => static::resolveLinkedShipment($record)?->destination_city_co ?? '—'),

                                Infolists\Components\TextEntry::make('dispatch_eta')
                                    ->label('Entrega Estimada')
                                    ->state(static fn (Package $record): string => static::resolveLinkedShipment($record)?->estimated_delivery_at?->format('d/m/Y') ?? 'Por confirmar'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Línea de Tiempo e Historial de Estados')
                    ->description('Recorrido cronológico completo desde el ingreso en bodega EE. UU. hasta la entrega en Colombia.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('public_timeline')
                            ->label('')
                            ->getStateUsing(static fn (Package $record) => $record->publicTimelineEvents())
                            ->schema([
                                Infolists\Components\Grid::make(4)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('occurred_at')
                                            ->label('Fecha y Hora')
                                            ->dateTime('d/m/Y H:i')
                                            ->icon('heroicon-o-calendar')
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Hito Logístico')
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
                                            ->label('Guía del Hito')
                                            ->placeholder('—')
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Observación')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function resolveLinkedShipment(Package $record): ?Shipment
    {
        if ($record->relationLoaded('shipments') && $record->shipments->isNotEmpty()) {
            return $record->shipments->sortByDesc('id')->first();
        }

        if ($record->relationLoaded('consolidation') && $record->consolidation !== null) {
            if ($record->consolidation->relationLoaded('shipments') && $record->consolidation->shipments->isNotEmpty()) {
                $shared = $record->consolidation->shipments
                    ->filter(static fn (Shipment $s): bool => $s->package_id === null)
                    ->sortByDesc('id')
                    ->first();

                if ($shared !== null) {
                    return $shared;
                }
            }
        }

        return $record->activeShipment();
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPackages::route('/'),
            'view' => Pages\ViewPackage::route('/{record}'),
        ];
    }
}
