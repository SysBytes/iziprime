<?php

declare(strict_types=1);

namespace App\Filament\Portal\Resources;

use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Portal\Resources\ShipmentResource\Pages;
use App\Filament\Portal\Support\PortalStatusBadge;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-americas';

    protected static ?string $navigationGroup = 'Mis Envíos';

    protected static ?string $navigationLabel = 'Envíos a Colombia';

    protected static ?string $modelLabel = 'Envío a Colombia';

    protected static ?string $pluralModelLabel = 'Envíos a Colombia';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'tracking_number';

    public static function getEloquentQuery(): Builder
    {
        $userId = auth()->id();

        return parent::getEloquentQuery()
            ->with(['user', 'liquidation', 'consolidation.latestLiquidation', 'consolidation.packages', 'package'])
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
            'liquidation.code',
            'user.locker_code',
        ];
    }

    /**
     * @param  Shipment  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Factura' => $record->liquidation?->code ?? ($record->consolidation?->latestLiquidation?->code ?? '—'),
            'Destino' => (string) ($record->destination_city_co ?? 'Colombia'),
            'Estado' => PortalStatusBadge::shipmentLabel($record->status),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Shipment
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
            ->defaultSort('dispatched_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('tracking_number')
                    ->label('Guía de Seguimiento')
                    ->description(static function (Shipment $record): string {
                        $parts = [];
                        if ($record->package?->weight_lb !== null) {
                            $parts[] = number_format((float) $record->package->weight_lb, 2, '.', ',') . ' lb';
                        }
                        if (filled($record->carrier)) {
                            $parts[] = $record->carrier;
                        }

                        return $parts !== [] ? implode(' · ', $parts) : 'IZIPrime Logistics';
                    })
                    ->placeholder('Por asignar')
                    ->searchable(['tracking_number', 'secondary_tracking_number', 'carrier'])
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Número de guía copiado')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('billing_invoice')
                    ->label('Factura')
                    ->state(static fn (Shipment $record): ?string => $record->liquidation?->code ?? $record->consolidation?->latestLiquidation?->code)
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-m-document-text')
                    ->placeholder('Sin factura')
                    ->description(static function (Shipment $record): ?string {
                        $liq = $record->liquidation ?? $record->consolidation?->latestLiquidation;
                        if ($liq === null) {
                            return null;
                        }

                        return $liq->payment_status instanceof PaymentStatus
                            ? $liq->payment_status->label()
                            : 'Pendiente';
                    }),

                Tables\Columns\TextColumn::make('destination_city_co')
                    ->label('Destino')
                    ->placeholder('Colombia')
                    ->description(static function (Shipment $record): ?string {
                        if (blank($record->secondary_tracking_number)) {
                            return null;
                        }

                        return filled($record->secondary_carrier)
                            ? "{$record->secondary_carrier}: {$record->secondary_tracking_number}"
                            : "Guía Nac: {$record->secondary_tracking_number}";
                    })
                    ->searchable(['destination_city_co', 'secondary_tracking_number'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentShortLabel($state))
                    ->color(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentColor($state))
                    ->icon(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentIcon($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('dispatched_at')
                    ->label('Despacho')
                    ->dateTime('d/m/y H:i')
                    ->placeholder('Pendiente')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado de la Guía')
                    ->options(PortalStatusBadge::shipmentFilterOptions()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-clock')
                    ->iconButton()
                    ->tooltip('Ver seguimiento completo'),
            ])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-paper-airplane')
            ->emptyStateHeading('Aún no tienes envíos despachados a Colombia')
            ->emptyStateDescription('Cuando tus paquetes sean consolidados y despachados desde nuestra bodega en Miami, verás aquí tu nuevo tracking internacional y cada evento de seguimiento hasta tu puerta.')
            ->emptyStateActions([
                Tables\Actions\Action::make('view_my_packages')
                    ->label('Ver Mis Guías en Bodega')
                    ->icon('heroicon-o-cube')
                    ->color('primary')
                    ->url(PackageResource::getUrl('index')),

                Tables\Actions\Action::make('create_prealert')
                    ->label('Prealertar Compra')
                    ->icon('heroicon-o-bell-alert')
                    ->color('gray')
                    ->url(PrealertResource::getUrl('create')),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Guía de Seguimiento y Estado Actual')
                    ->description('Seguimiento independiente de tu guía hacia Colombia.')
                    ->icon('heroicon-o-globe-americas')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('tracking_number')
                                    ->label('Número de Guía')
                                    ->placeholder('En proceso de asignación')
                                    ->icon('heroicon-o-qr-code')
                                    ->copyable()
                                    ->copyMessage('Número de guía copiado')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('status')
                                    ->label('Estado Actual')
                                    ->badge()
                                    ->formatStateUsing(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentLabel($state))
                                    ->color(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentColor($state))
                                    ->icon(static fn (ShipmentStatus|string|null $state): string => PortalStatusBadge::shipmentIcon($state)),

                                Infolists\Components\TextEntry::make('billing_invoice_summary')
                                    ->label('Factura (Cobro)')
                                    ->state(static function (Shipment $record): string {
                                        $liq = $record->liquidation ?? $record->consolidation?->latestLiquidation;
                                        if ($liq === null) {
                                            return 'Sin factura asociada';
                                        }

                                        $payLabel = $liq->payment_status instanceof PaymentStatus
                                            ? $liq->payment_status->label()
                                            : 'Pendiente';

                                        return "{$liq->code} · {$payLabel}";
                                    })
                                    ->badge()
                                    ->color('gray'),

                                Infolists\Components\TextEntry::make('package.weight_lb')
                                    ->label('Peso Registrado')
                                    ->suffix(' lb')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('carrier')
                                    ->label('Transportadora')
                                    ->placeholder('IZIPrime Air Cargo')
                                    ->icon('heroicon-o-paper-airplane'),

                                Infolists\Components\TextEntry::make('secondary_tracking_number')
                                    ->label('Guía Nacional Colombia / Última Milla')
                                    ->placeholder('Se asigna al ingresar a reparto nacional')
                                    ->formatStateUsing(static function (?string $state, Shipment $record): string {
                                        if ($state === null || $state === '') {
                                            return '—';
                                        }

                                        return filled($record->secondary_carrier)
                                            ? "{$state} ({$record->secondary_carrier})"
                                            : $state;
                                    })
                                    ->copyable(),
                            ]),
                    ]),

                Infolists\Components\Section::make('Destino de Entrega en Colombia')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('recipient_name')
                                    ->label('Destinatario')
                                    ->placeholder('Titular del casillero')
                                    ->icon('heroicon-o-user'),

                                Infolists\Components\TextEntry::make('destination_city_co')
                                    ->label('Ciudad Destino')
                                    ->placeholder('Colombia')
                                    ->icon('heroicon-o-building-office-2'),

                                Infolists\Components\TextEntry::make('destination_address_co')
                                    ->label('Dirección en Colombia')
                                    ->placeholder('Registrada en perfil'),

                                Infolists\Components\TextEntry::make('dispatched_at')
                                    ->label('Fecha de Despacho')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('Pendiente'),

                                Infolists\Components\TextEntry::make('estimated_delivery_at')
                                    ->label('Entrega Estimada')
                                    ->date('d/m/Y')
                                    ->placeholder('Por confirmar'),

                                Infolists\Components\TextEntry::make('delivered_at')
                                    ->label('Entregado el')
                                    ->dateTime('d/m/Y H:i')
                                    ->placeholder('En tránsito'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Paquetes Incluidos en este Despacho')
                    ->description('Compras recibidas en EE. UU. que viajan bajo este tracking hacia Colombia.')
                    ->icon('heroicon-o-squares-plus')
                    ->visible(static fn (Shipment $record): bool => $record->package_id === null && ($record->consolidation?->packages?->isNotEmpty() ?? false))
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
                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Tracking Origen EE. UU.')
                                            ->icon('heroicon-o-qr-code')
                                            ->copyable()
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('carrier')
                                            ->label('Transportadora EE. UU.')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('weight_lb')
                                            ->label('Peso (lb)')
                                            ->suffix(' lb')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('status')
                                            ->label('Estado Paquete')
                                            ->badge()
                                            ->formatStateUsing(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsLabel($state))
                                            ->color(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsColor($state))
                                            ->icon(static fn (LogisticsStatus|string|null $state): string => PortalStatusBadge::logisticsIcon($state)),
                                    ]),
                            ]),
                    ]),

                Infolists\Components\Section::make('Historial Cronológico de Eventos')
                    ->description('Trazabilidad completa paso a paso desde la prealerta hasta la entrega final en Colombia.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('timeline_events')
                            ->label('')
                            ->getStateUsing(static fn (Shipment $record) => $record->timelineEvents())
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
                                            ->label('Guía del Evento')
                                            ->placeholder('—')
                                            ->formatStateUsing(static function (?string $state, $record): string {
                                                $secondary = $record->secondary_tracking_number ?? null;

                                                if (filled($state) && filled($secondary)) {
                                                    return "{$state} · Nac: {$secondary}";
                                                }

                                                return (string) ($state ?? $secondary ?? '—');
                                            })
                                            ->copyable(),

                                        Infolists\Components\TextEntry::make('description')
                                            ->label('Detalle')
                                            ->placeholder('Actualización de estado logístico.')
                                            ->columnSpan(3),

                                        Infolists\Components\TextEntry::make('is_reshipment')
                                            ->label('Modalidad')
                                            ->badge()
                                            ->formatStateUsing(static fn (bool $state): string => $state ? 'Reenvío Nacional' : 'Flujo Estándar')
                                            ->color(static fn (bool $state): string => $state ? 'warning' : 'gray'),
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
            'index' => Pages\ListShipments::route('/'),
            'view' => Pages\ViewShipment::route('/{record}'),
        ];
    }
}
