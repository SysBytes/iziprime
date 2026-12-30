<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SystemErrorLogResource\Pages;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\Developer\SystemErrorLoggerService;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SystemErrorLogResource extends Resource
{
    protected static ?string $model = SystemErrorLog::class;

    protected static ?string $slug = 'system-errors';

    protected static ?string $navigationIcon = 'heroicon-o-bug-ant';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Errores 500';

    protected static ?string $modelLabel = 'Error del Sistema';

    protected static ?string $pluralModelLabel = 'Errores del Sistema (500)';

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->isDeveloper();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }

        try {
            if (! Schema::hasTable('system_error_logs')) {
                return null;
            }

            $count = SystemErrorLog::query()->unresolved()->count();

            return $count > 0 ? (string) $count : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user:id,name,email,role']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')
                    ->label('Fecha')
                    ->dateTime('d/m/y H:i:s')
                    ->description(static fn (SystemErrorLog $record): string => "HTTP {$record->status_code} · " . ($record->method ?? 'WEB'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('message')
                    ->label('Error / Excepción')
                    ->limit(70)
                    ->tooltip(static fn (SystemErrorLog $record): string => $record->message)
                    ->description(static fn (SystemErrorLog $record): string => class_basename($record->exception_class) . ' · ' . $record->shortLocation())
                    ->searchable(['message', 'exception_class', 'file'])
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('url')
                    ->label('Ruta / Usuario')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? Str::limit((string) (parse_url($state, PHP_URL_PATH) ?: $state), 42) : 'Consola / CLI')
                    ->description(static fn (SystemErrorLog $record): string => $record->user?->email ?? ($record->ip_address ?? 'Sin sesión'))
                    ->searchable(['url', 'ip_address']),

                Tables\Columns\TextColumn::make('is_resolved')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(static fn (bool $state): string => $state ? 'Resuelto' : 'Pendiente')
                    ->color(static fn (bool $state): string => $state ? 'success' : 'danger')
                    ->icon(static fn (bool $state): string => $state ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-circle')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_resolved')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Resueltos')
                    ->falseLabel('Pendientes'),

                Tables\Filters\Filter::make('occurred_at')
                    ->label('Rango de Fecha')
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label('Desde')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        Forms\Components\DatePicker::make('until')
                            ->label('Hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => $query
                        ->when(
                            filled($data['from'] ?? null),
                            static fn (Builder $q): Builder => $q->whereDate('occurred_at', '>=', (string) $data['from']),
                        )
                        ->when(
                            filled($data['until'] ?? null),
                            static fn (Builder $q): Builder => $q->whereDate('occurred_at', '<=', (string) $data['until']),
                        ))
                    ->indicateUsing(static function (array $data): array {
                        $indicators = [];
                        if (filled($data['from'] ?? null)) {
                            $indicators['from'] = 'Desde: ' . Carbon::parse((string) $data['from'])->format('d/m/Y');
                        }
                        if (filled($data['until'] ?? null)) {
                            $indicators['until'] = 'Hasta: ' . Carbon::parse((string) $data['until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('toggle_resolved')
                    ->icon(static fn (SystemErrorLog $record): string => $record->is_resolved ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-check-circle')
                    ->iconButton()
                    ->color(static fn (SystemErrorLog $record): string => $record->is_resolved ? 'gray' : 'success')
                    ->tooltip(static fn (SystemErrorLog $record): string => $record->is_resolved ? 'Reabrir error' : 'Marcar como resuelto')
                    ->action(static function (SystemErrorLog $record): void {
                        $developer = auth()->user();
                        if (! $developer instanceof User) {
                            return;
                        }

                        $nextState = ! $record->is_resolved;
                        app(SystemErrorLoggerService::class)->setResolvedState(
                            ids: [(int) $record->getKey()],
                            developer: $developer,
                            resolved: $nextState,
                        );

                        Notification::make()
                            ->title($nextState ? 'Error marcado como resuelto' : 'Error reabierto')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\ViewAction::make()
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver traza completa'),

                Tables\Actions\DeleteAction::make()
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->tooltip('Eliminar registro'),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('mark_selected_resolved')
                    ->label('Marcar como resueltos')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->deselectRecordsAfterCompletion()
                    ->action(static function (Collection $records): void {
                        $developer = auth()->user();
                        if (! $developer instanceof User) {
                            return;
                        }

                        $count = app(SystemErrorLoggerService::class)->setResolvedState(
                            ids: $records->pluck('id')->all(),
                            developer: $developer,
                            resolved: true,
                        );

                        Notification::make()
                            ->title("{$count} error(es) marcado(s) como resuelto(s)")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\DeleteBulkAction::make()
                    ->label('Eliminar seleccionados'),
            ])
            ->emptyStateIcon('heroicon-o-shield-check')
            ->emptyStateHeading('No se han registrado errores 500')
            ->emptyStateDescription('Cualquier excepción interna no controlada (HTTP 500+) quedará registrada automáticamente aquí con su traza completa.');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Resumen de la Excepción')
                    ->icon('heroicon-o-bug-ant')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('status_code')
                                    ->label('Código HTTP')
                                    ->badge()
                                    ->color('danger')
                                    ->prefix('HTTP '),

                                Infolists\Components\TextEntry::make('is_resolved')
                                    ->label('Estado')
                                    ->badge()
                                    ->formatStateUsing(static fn (bool $state): string => $state ? 'Resuelto' : 'Pendiente')
                                    ->color(static fn (bool $state): string => $state ? 'success' : 'danger'),

                                Infolists\Components\TextEntry::make('occurred_at')
                                    ->label('Ocurrió el')
                                    ->dateTime('d/m/Y H:i:s'),

                                Infolists\Components\TextEntry::make('user.email')
                                    ->label('Usuario en Sesión')
                                    ->placeholder('Sin sesión / Invitado'),

                                Infolists\Components\TextEntry::make('exception_class')
                                    ->label('Clase de Excepción')
                                    ->copyable()
                                    ->weight('bold')
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('file')
                                    ->label('Archivo y Línea')
                                    ->formatStateUsing(static fn (?string $state, SystemErrorLog $record): string => $state !== null
                                        ? ($record->line !== null ? "{$state}:{$record->line}" : $state)
                                        : '—')
                                    ->copyable()
                                    ->columnSpan(2),

                                Infolists\Components\TextEntry::make('message')
                                    ->label('Mensaje del Error')
                                    ->copyable()
                                    ->weight('bold')
                                    ->columnSpanFull(),
                            ]),
                    ]),

                Infolists\Components\Section::make('Petición HTTP y Contexto')
                    ->icon('heroicon-o-globe-alt')
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->schema([
                                Infolists\Components\TextEntry::make('method')
                                    ->label('Método')
                                    ->badge()
                                    ->color('gray'),

                                Infolists\Components\TextEntry::make('ip_address')
                                    ->label('Dirección IP')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('user_agent')
                                    ->label('Navegador / User-Agent')
                                    ->limit(60)
                                    ->tooltip(static fn (SystemErrorLog $record): ?string => $record->user_agent)
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('url')
                                    ->label('URL Completa')
                                    ->copyable()
                                    ->placeholder('Ejecución por consola')
                                    ->columnSpanFull(),

                                Infolists\Components\TextEntry::make('formatted_context')
                                    ->label('Payload Sanitizado (JSON)')
                                    ->state(static fn (SystemErrorLog $record): string => json_encode(
                                        $record->context ?? [],
                                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                                    ) ?: '{}')
                                    ->fontFamily('mono')
                                    ->copyable()
                                    ->columnSpanFull(),
                            ]),
                    ]),

                Infolists\Components\Section::make('Stack Trace Completo')
                    ->icon('heroicon-o-code-bracket')
                    ->schema([
                        Infolists\Components\TextEntry::make('trace')
                            ->label('')
                            ->fontFamily('mono')
                            ->copyable()
                            ->placeholder('Sin traza registrada.')
                            ->extraAttributes([
                                'style' => 'white-space: pre-wrap; word-break: break-word; background: #0f172a; color: #e2e8f0; padding: 1rem; border-radius: 0.75rem; font-size: 0.78rem; max-height: 30rem; overflow-y: auto; display: block;',
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSystemErrorLogs::route('/'),
            'view' => Pages\ViewSystemErrorLog::route('/{record}'),
        ];
    }
}
