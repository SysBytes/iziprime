<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Pages\ScanPackagePage;
use App\Filament\Admin\Resources\PackageResource;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\Package;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Str;

class PendingPackagesWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega())
            && app(OperationalSettingsService::class)->warehouseScannerEnabled();
    }

    public function table(Table $table): Table
    {
        $warehouseService = app(ActiveWarehouseService::class);
        $activeWarehouse = $warehouseService->active();
        $warehouseId = $activeWarehouse?->getKey();
        $scopeLabel = $activeWarehouse?->shortLabel() ?? 'Todas las bodegas';

        return $table
            ->heading("Paquetes Pendientes Por Asociar · {$scopeLabel}")
            ->description('Paquetes escaneados sin prealerta activa listos para vincular a un cliente.')
            ->query(
                Package::query()
                    ->with(['warehouse'])
                    ->forWarehouse($warehouseId)
                    ->unassociated()
                    ->latest('received_at')
            )
            ->defaultPaginationPageOption(5)
            ->headerActions([
                Tables\Actions\Action::make('open_scanner')
                    ->label('Abrir Escáner de Bodega')
                    ->icon('heroicon-o-qr-code')
                    ->color('primary')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->warehouseScannerEnabled())
                    ->url(ScanPackagePage::getUrl()),

                Tables\Actions\Action::make('view_all_packages')
                    ->label('Ver todos')
                    ->icon('heroicon-o-cube')
                    ->color('gray')
                    ->url(PackageResource::getUrl('index', ['activeTab' => 'por_asociar'])),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('warehouse_code')
                    ->label('Bodega / Tracking')
                    ->formatStateUsing(static fn (string $state, Package $record): string => filled($record->warehouse?->code)
                        ? "{$state} ({$record->warehouse->code})"
                        : $state)
                    ->description(static fn (Package $record): string => Str::limit($record->tracking_number, 32))
                    ->tooltip(static fn (Package $record): string => "Tracking: {$record->tracking_number}")
                    ->copyable()
                    ->copyableState(static fn (Package $record): string => $record->tracking_number)
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('locker_code_received')
                    ->label('Casillero en Etiqueta')
                    ->placeholder('Sin etiqueta')
                    ->badge()
                    ->color('warning'),

                Tables\Columns\TextColumn::make('carrier')
                    ->label('Transportadora')
                    ->placeholder('—')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn ($state): string => AdminStatusBadge::shortLabel($state))
                    ->color(static fn ($state): string => AdminStatusBadge::color($state))
                    ->icon(static fn ($state): string => AdminStatusBadge::icon($state)),

                Tables\Columns\TextColumn::make('received_at')
                    ->label('Recibido')
                    ->dateTime('d/m/y H:i')
                    ->placeholder('—'),
            ])
            ->actions([
                PackageResource::makeTableAssignClientAction(),

                Tables\Actions\Action::make('view')
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver detalle')
                    ->url(static fn (Package $record): string => PackageResource::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateIcon('heroicon-o-check-badge')
            ->emptyStateHeading('No hay paquetes pendientes por asociar')
            ->emptyStateDescription('Todos los paquetes recibidos en esta bodega ya están vinculados a un cliente.')
            ->emptyStateActions([
                Tables\Actions\Action::make('scan_new')
                    ->label('Ir al Escáner de Bodega')
                    ->icon('heroicon-o-qr-code')
                    ->color('primary')
                    ->visible(static fn (): bool => app(OperationalSettingsService::class)->warehouseScannerEnabled())
                    ->url(ScanPackagePage::getUrl()),
            ]);
    }
}
