<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SystemErrorLogResource\Pages;

use App\Filament\Admin\Resources\SystemErrorLogResource;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\Developer\SystemErrorLoggerService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSystemErrorLogs extends ListRecords
{
    protected static string $resource = SystemErrorLogResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('purge_resolved')
                ->label('Limpiar Resueltos')
                ->icon('heroicon-o-check-circle')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Eliminar errores ya resueltos')
                ->modalDescription('Se eliminarán únicamente los errores marcados como Resueltos.')
                ->action(static function (): void {
                    $developer = auth()->user();
                    if (! $developer instanceof User) {
                        return;
                    }

                    $deleted = app(SystemErrorLoggerService::class)->purgeResolved($developer);

                    Notification::make()
                        ->title("Se limpiaron {$deleted} error(es) resuelto(s)")
                        ->success()
                        ->send();
                }),

            Actions\Action::make('purge_all')
                ->label('Vaciar Historial')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Vaciar todo el historial de errores 500')
                ->modalDescription('Esta acción eliminará todos los registros de errores 500 almacenados.')
                ->action(static function (): void {
                    $developer = auth()->user();
                    if (! $developer instanceof User) {
                        return;
                    }

                    $deleted = app(SystemErrorLoggerService::class)->purgeAll($developer);

                    Notification::make()
                        ->title("Historial vaciado ({$deleted} registro(s) eliminado(s))")
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'unresolved' => Tab::make('Pendientes')
                ->icon('heroicon-m-exclamation-circle')
                ->badge(static fn (): int => SystemErrorLog::query()->unresolved()->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->unresolved()),

            'resolved' => Tab::make('Resueltos')
                ->icon('heroicon-m-check-circle')
                ->badge(static fn (): int => SystemErrorLog::query()->resolved()->count())
                ->badgeColor('success')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->resolved()),

            'all' => Tab::make('Todos')
                ->icon('heroicon-m-squares-2x2')
                ->badge(static fn (): int => SystemErrorLog::query()->count()),
        ];
    }
}
