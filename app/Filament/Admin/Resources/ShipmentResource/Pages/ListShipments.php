<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ShipmentResource\Pages;

use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\ShipmentResource;
use App\Filament\Admin\Support\AdminStatusBadge;
use App\Models\GuideImportBatch;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\ShipmentTrackingService;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ListShipments extends ListRecords
{
    protected static string $resource = ShipmentResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('batch_update_status')
                ->label('Cambiar Estado en Lote')
                ->icon('heroicon-o-squares-2x2')
                ->color('primary')
                ->modalHeading('Actualizar Estado de Guías en Lote')
                ->modalDescription('Elige qué guías deseas mover y selecciona la nueva etapa oficial de IZIPrime.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Aplicar cambio en lote')
                ->fillForm(static fn (): array => [
                    'selection_mode' => 'current_status',
                    'from_status' => ShipmentStatus::Despachado->value,
                    'status' => ShipmentStatus::EnTransito->value,
                    'occurred_at' => now(),
                    'is_public' => true,
                ])
                ->form(static function (): array {
                    $warehouseId = app(ActiveWarehouseService::class)->activeId();

                    return [
                        Forms\Components\Radio::make('selection_mode')
                            ->label('¿Qué guías deseas actualizar?')
                            ->options([
                                'current_status' => 'Por estado actual (ej. pasar todas de Aerolínea a Aduana)',
                                'import_batch' => 'Por lote importado de ControlBox (IMP-XXXXX)',
                                'manual_guides' => 'Seleccionar o pegar números de guía',
                            ])
                            ->default('current_status')
                            ->live()
                            ->required(),

                        Forms\Components\Select::make('from_status')
                            ->label('Estado actual de las guías a mover')
                            ->options(AdminStatusBadge::shipmentFilterOptions())
                            ->default(ShipmentStatus::Despachado->value)
                            ->native(false)
                            ->live()
                            ->visible(static fn (Get $get): bool => $get('selection_mode') === 'current_status')
                            ->required(static fn (Get $get): bool => $get('selection_mode') === 'current_status'),

                        Forms\Components\Select::make('import_batch_id')
                            ->label('Lote importado de ControlBox')
                            ->options(static fn (): array => GuideImportBatch::query()
                                ->orderByDesc('id')
                                ->limit(30)
                                ->get()
                                ->mapWithKeys(static fn (GuideImportBatch $b): array => [
                                    $b->getKey() => "{$b->code} · {$b->original_filename} ({$b->imported_count} guía(s))",
                                ])
                                ->all())
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->visible(static fn (Get $get): bool => $get('selection_mode') === 'import_batch')
                            ->required(static fn (Get $get): bool => $get('selection_mode') === 'import_batch'),

                        Forms\Components\Select::make('shipment_ids')
                            ->label('Seleccionar guías (opcional)')
                            ->multiple()
                            ->searchable()
                            ->live()
                            ->options(static fn (): array => Shipment::query()
                                ->forWarehouse($warehouseId)
                                ->orderByDesc('id')
                                ->limit(200)
                                ->get()
                                ->mapWithKeys(static fn (Shipment $s): array => [
                                    $s->getKey() => "{$s->tracking_number} · " . AdminStatusBadge::shipmentShortLabel($s->status),
                                ])
                                ->all())
                            ->visible(static fn (Get $get): bool => $get('selection_mode') === 'manual_guides'),

                        Forms\Components\Textarea::make('tracking_numbers_text')
                            ->label('O pega números de guía (separados por coma, espacio o salto de línea)')
                            ->rows(3)
                            ->live(debounce: 300)
                            ->placeholder("BOG0168108039\nBOG0168108038\nRNE0168107766")
                            ->visible(static fn (Get $get): bool => $get('selection_mode') === 'manual_guides'),

                        Forms\Components\Placeholder::make('affected_preview')
                            ->label('Guías que se actualizarán')
                            ->content(static function (Get $get) use ($warehouseId): string {
                                $ids = app(ShipmentTrackingService::class)->resolveShipmentIdsForBatch([
                                    'selection_mode' => $get('selection_mode'),
                                    'from_status' => $get('from_status'),
                                    'import_batch_id' => $get('import_batch_id'),
                                    'shipment_ids' => $get('shipment_ids'),
                                    'tracking_numbers_text' => $get('tracking_numbers_text'),
                                ], $warehouseId);

                                $count = count($ids);

                                return $count > 0
                                    ? "Se actualizarán {$count} guía(s)."
                                    : 'No hay guías que coincidan con este criterio.';
                            }),

                        ...ShipmentResource::milestoneFormSchema(),
                    ];
                })
                ->action(static function (array $data, Actions\Action $action): void {
                    $operator = auth()->user();

                    if (! $operator instanceof User) {
                        Notification::make()->title('Sesión no válida')->danger()->send();
                        $action->halt();

                        return;
                    }

                    $warehouseId = app(ActiveWarehouseService::class)->activeId();

                    try {
                        $updated = app(ShipmentTrackingService::class)->bulkChangeStatusByCriteria(
                            criteria: [
                                'selection_mode' => $data['selection_mode'] ?? 'current_status',
                                'from_status' => $data['from_status'] ?? null,
                                'import_batch_id' => $data['import_batch_id'] ?? null,
                                'shipment_ids' => $data['shipment_ids'] ?? [],
                                'tracking_numbers_text' => $data['tracking_numbers_text'] ?? '',
                            ],
                            operator: $operator,
                            data: $data,
                            warehouseId: $warehouseId,
                        );

                        $targetStatus = ShipmentStatus::from((string) $data['status']);

                        Notification::make()
                            ->title("Estado actualizado en {$updated} guía(s)")
                            ->body("Nueva etapa: {$targetStatus->label()} — {$targetStatus->description()}")
                            ->icon('heroicon-o-check-circle')
                            ->success()
                            ->send();
                    } catch (ValidationException|AuthorizationException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            : $exception->getMessage();

                        Notification::make()
                            ->title('No se pudo actualizar en lote')
                            ->body($message)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),

            Actions\CreateAction::make()
                ->label('Registrar Guía Propia')
                ->icon('heroicon-o-paper-airplane'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();
        $countByStatus = static fn (ShipmentStatus $status): int => Shipment::query()
            ->forWarehouse($warehouseId)
            ->where('status', $status->value)
            ->count();

        return [
            'all' => Tab::make('Todas')
                ->icon('heroicon-m-squares-2x2')
                ->badge(static fn (): int => Shipment::query()->forWarehouse($warehouseId)->count()),

            'envio' => Tab::make('Envío iziprime')
                ->icon('heroicon-m-shopping-cart')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::Pendiente))
                ->badgeColor('gray')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::Pendiente->value)),

            'consolidado' => Tab::make('Consolidado')
                ->icon('heroicon-m-cube')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::Despachado))
                ->badgeColor('indigo')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::Despachado->value)),

            'aerolinea' => Tab::make('Aerolínea')
                ->icon('heroicon-m-paper-airplane')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::EnTransito))
                ->badgeColor('blue')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::EnTransito->value)),

            'aduana' => Tab::make('Aduana')
                ->icon('heroicon-m-shield-check')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::EnAduana))
                ->badgeColor('warning')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::EnAduana->value)),

            'bodega_bogota' => Tab::make('Bodega Bogotá')
                ->icon('heroicon-m-building-storefront')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::EnReparto))
                ->badgeColor('info')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::EnReparto->value)),

            'entregado' => Tab::make('Entregado')
                ->icon('heroicon-m-check-badge')
                ->badge(static fn (): int => $countByStatus(ShipmentStatus::Entregado))
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', ShipmentStatus::Entregado->value)),
        ];
    }
}
