<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Pages\ImportExternalGuidesPage;
use App\Filament\Admin\Resources\GuideImportBatchResource\Pages;
use App\Models\GuideImportBatch;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\LogisticsCleanupService;
use Filament\Forms;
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

class GuideImportBatchResource extends Resource
{
    protected static ?string $model = GuideImportBatch::class;

    protected static ?string $slug = 'guide-imports';

    protected static ?string $navigationIcon = 'heroicon-o-document-arrow-up';

    protected static ?string $navigationGroup = 'Guías';

    protected static ?string $navigationLabel = 'Historial Importaciones';

    protected static ?string $modelLabel = 'Lote Importado';

    protected static ?string $pluralModelLabel = 'Lotes de Importación';

    protected static ?int $navigationSort = 3;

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
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $warehouseId = app(ActiveWarehouseService::class)->activeId();

        return parent::getEloquentQuery()
            ->with(['warehouse', 'importedBy'])
            ->forWarehouse($warehouseId);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'code',
            'original_filename',
        ];
    }

    /**
     * @param  GuideImportBatch  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Archivo' => $record->original_filename,
            'Guías Importadas' => "{$record->imported_count} de {$record->total_rows}",
            'Total USD' => 'USD $' . number_format((float) $record->total_usd, 2, '.', ','),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('Lote / Archivo')
                    ->description(static fn (GuideImportBatch $record): string => $record->original_filename)
                    ->searchable(['code', 'original_filename'])
                    ->sortable()
                    ->copyable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('detected_format')
                    ->label('Formato')
                    ->badge()
                    ->color('blue')
                    ->formatStateUsing(static fn (string $state, GuideImportBatch $record): string => $record->formatLabel()),

                Tables\Columns\TextColumn::make('imported_count')
                    ->label('Resultado')
                    ->badge()
                    ->color('success')
                    ->formatStateUsing(static fn (int $state, GuideImportBatch $record): string => "{$state} importada(s)")
                    ->description(static function (GuideImportBatch $record): ?string {
                        $novelties = $record->duplicate_count + $record->skipped_count;

                        return $novelties > 0
                            ? "{$record->duplicate_count} dup. · {$record->skipped_count} omit."
                            : 'Sin novedades';
                    }),

                Tables\Columns\TextColumn::make('total_usd')
                    ->label('Total USD / COP')
                    ->formatStateUsing(static fn (mixed $state): string => 'USD $' . number_format((float) $state, 2, '.', ','))
                    ->description(static fn (GuideImportBatch $record): string => sprintf(
                        'COP $%s · %s lb',
                        number_format((float) $record->total_cop, 0, ',', '.'),
                        number_format((float) $record->total_weight_lb, 2, '.', ','),
                    ))
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/y H:i')
                    ->description(static fn (GuideImportBatch $record): ?string => $record->importedBy?->name)
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('detected_format')
                    ->label('Formato')
                    ->options([
                        'html_xls' => 'HTML (.xls)',
                        'biff8_xls' => 'Excel 97-2003 (.xls)',
                        'xml_xls' => 'XML Excel (.xls)',
                        'xlsx' => 'Excel (.xlsx)',
                        'csv' => 'CSV (.csv)',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver resumen de guías y novedades'),

                Tables\Actions\Action::make('rollback_batch')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->color('danger')
                    ->tooltip('Revertir y limpiar lote importado')
                    ->modalHeading(static fn (GuideImportBatch $record): string => "Revertir Lote Importado · {$record->code}")
                    ->modalDescription('Se eliminarán el lote, sus facturas pendientes y sus consolidaciones. Las facturas ya pagadas o despachadas están protegidas.')
                    ->modalSubmitActionLabel('Confirmar reversión')
                    ->form(static::rollbackModeFormSchema())
                    ->action(static function (GuideImportBatch $record, array $data, Tables\Actions\Action $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            Notification::make()->title('Sesión no válida')->danger()->send();
                            $action->halt();

                            return;
                        }

                        try {
                            $deletePackages = ($data['cleanup_mode'] ?? 'delete_packages') === 'delete_packages';
                            $summary = app(LogisticsCleanupService::class)->rollbackImportBatch(
                                batch: $record,
                                operator: $operator,
                                deletePackages: $deletePackages,
                            );

                            LiquidationResource::sendCleanupNotification($summary);
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo revertir el lote')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('rollback_selected_batches')
                    ->label('Revertir Lotes Seleccionados')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->modalHeading('Revertir Lotes de Importación Seleccionados')
                    ->modalSubmitActionLabel('Confirmar reversión')
                    ->form(static::rollbackModeFormSchema())
                    ->action(static function (Collection $records, array $data, Tables\Actions\BulkAction $action): void {
                        $operator = auth()->user();

                        if (! $operator instanceof User) {
                            Notification::make()->title('Sesión no válida')->danger()->send();
                            $action->halt();

                            return;
                        }

                        try {
                            $deletePackages = ($data['cleanup_mode'] ?? 'delete_packages') === 'delete_packages';
                            $cleanupService = app(LogisticsCleanupService::class);
                            $totals = [
                                'liquidations_deleted' => 0,
                                'consolidations_deleted' => 0,
                                'shipments_deleted' => 0,
                                'packages_released' => 0,
                                'packages_deleted' => 0,
                            ];

                            foreach ($records as $batch) {
                                if (! $batch instanceof GuideImportBatch) {
                                    continue;
                                }

                                $res = $cleanupService->rollbackImportBatch($batch, $operator, $deletePackages);
                                $totals['liquidations_deleted'] += $res['liquidations_deleted'];
                                $totals['consolidations_deleted'] += $res['consolidations_deleted'];
                                $totals['shipments_deleted'] += (int) ($res['shipments_deleted'] ?? 0);
                                $totals['packages_released'] += $res['packages_released'];
                                $totals['packages_deleted'] += $res['packages_deleted'];
                            }

                            LiquidationResource::sendCleanupNotification($totals);
                        } catch (ValidationException|AuthorizationException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (string) (collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                                : $exception->getMessage();

                            Notification::make()
                                ->title('No se pudo revertir la selección')
                                ->body($message)
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->emptyStateIcon('heroicon-o-arrow-up-tray')
            ->emptyStateHeading('Aún no se han importado lotes de guías')
            ->emptyStateDescription('Sube archivos .xls (incluso con estructura HTML), .xlsx o .csv exportados por sistemas externos para registrar paquetes y liquidaciones en segundos.')
            ->emptyStateActions([
                Tables\Actions\Action::make('go_to_importer')
                    ->label('Importar Lote de Guías')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->url(ImportExternalGuidesPage::getUrl()),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Resumen del Lote Importado')
                    ->icon('heroicon-o-document-check')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('code')
                                    ->label('Código Lote')
                                    ->copyable()
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('original_filename')
                                    ->label('Archivo Origen'),

                                Infolists\Components\TextEntry::make('detected_format')
                                    ->label('Formato Detectado')
                                    ->badge()
                                    ->color('blue')
                                    ->formatStateUsing(static fn (string $state, GuideImportBatch $record): string => $record->formatLabel()),

                                Infolists\Components\TextEntry::make('warehouse.name')
                                    ->label('Bodega')
                                    ->placeholder('Principal'),

                                Infolists\Components\TextEntry::make('imported_count')
                                    ->label('Guías Importadas')
                                    ->badge()
                                    ->color('success')
                                    ->suffix(' guía(s)'),

                                Infolists\Components\TextEntry::make('duplicate_count')
                                    ->label('Duplicadas Bloqueadas')
                                    ->badge()
                                    ->color(static fn (int $state): string => $state > 0 ? 'danger' : 'gray'),

                                Infolists\Components\TextEntry::make('skipped_count')
                                    ->label('Omitidas Manualmente')
                                    ->badge()
                                    ->color(static fn (int $state): string => $state > 0 ? 'warning' : 'gray'),

                                Infolists\Components\TextEntry::make('total_weight_lb')
                                    ->label('Peso Total Importado')
                                    ->suffix(' lb'),

                                Infolists\Components\TextEntry::make('trm_cop')
                                    ->label('TRM Congelada')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 2, ',', '.') . ' COP'),

                                Infolists\Components\TextEntry::make('total_usd')
                                    ->label('Total Lote USD')
                                    ->money('USD')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('total_cop')
                                    ->label('Total Lote COP')
                                    ->formatStateUsing(static fn (mixed $state): string => '$' . number_format((float) ($state ?? 0), 0, ',', '.') . ' COP')
                                    ->weight('bold'),

                                Infolists\Components\TextEntry::make('importedBy.name')
                                    ->label('Importado por')
                                    ->placeholder('—'),
                            ]),
                    ]),

                Infolists\Components\Section::make('Guías Importadas y Liquidadas')
                    ->icon('heroicon-o-cube')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('imported_items')
                            ->label('')
                            ->schema([
                                Infolists\Components\Grid::make(6)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Guía Consolidada')
                                            ->copyable()
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('shipment_code')
                                            ->label('Despacho')
                                            ->badge()
                                            ->color('success')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('warehouse_code')
                                            ->label('Paquete')
                                            ->badge()
                                            ->color('blue')
                                            ->placeholder('—'),

                                        Infolists\Components\TextEntry::make('liquidation_code')
                                            ->label('Liquidación')
                                            ->badge()
                                            ->color('indigo'),

                                        Infolists\Components\TextEntry::make('locker_code')
                                            ->label('Cliente')
                                            ->formatStateUsing(static fn (?string $state): string => $state ?? '—'),

                                        Infolists\Components\TextEntry::make('total_usd')
                                            ->label('Total USD')
                                            ->money('USD')
                                            ->weight('bold'),
                                    ]),
                            ]),
                    ]),

                Infolists\Components\Section::make('Novedades y Duplicados Omitidos')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->visible(static fn (GuideImportBatch $record): bool => ! empty($record->novelties))
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('novelties')
                            ->label('')
                            ->schema([
                                Infolists\Components\Grid::make(3)
                                    ->schema([
                                        Infolists\Components\TextEntry::make('line_number')
                                            ->label('Línea Archivo')
                                            ->prefix('#'),

                                        Infolists\Components\TextEntry::make('tracking_number')
                                            ->label('Guía')
                                            ->weight('bold'),

                                        Infolists\Components\TextEntry::make('detail')
                                            ->label('Motivo'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return list<Forms\Components\Component>
     */
    public static function rollbackModeFormSchema(): array
    {
        return [
            Forms\Components\Radio::make('cleanup_mode')
                ->label('¿Qué deseas hacer con las guías creadas por este lote?')
                ->options([
                    'delete_packages' => 'Eliminar lote, facturas y también las guías importadas (permite volver a subir el archivo Excel desde cero)',
                    'release_packages' => 'Eliminar lote y facturas, pero conservar las guías en estado "En Bodega"',
                ])
                ->default('delete_packages')
                ->required(),
        ];
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGuideImportBatches::route('/'),
            'view' => Pages\ViewGuideImportBatch::route('/{record}'),
        ];
    }
}
