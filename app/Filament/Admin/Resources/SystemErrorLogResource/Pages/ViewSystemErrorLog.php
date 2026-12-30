<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SystemErrorLogResource\Pages;

use App\Filament\Admin\Resources\SystemErrorLogResource;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\Developer\SystemErrorLoggerService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewSystemErrorLog extends ViewRecord
{
    protected static string $resource = SystemErrorLogResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('toggle_resolved')
                ->label(fn (): string => ($this->record instanceof SystemErrorLog && $this->record->is_resolved)
                    ? 'Reabrir Error'
                    : 'Marcar como Resuelto')
                ->icon(fn (): string => ($this->record instanceof SystemErrorLog && $this->record->is_resolved)
                    ? 'heroicon-o-arrow-uturn-left'
                    : 'heroicon-o-check-circle')
                ->color(fn (): string => ($this->record instanceof SystemErrorLog && $this->record->is_resolved)
                    ? 'gray'
                    : 'success')
                ->action(function (): void {
                    $developer = auth()->user();
                    if (! $developer instanceof User || ! $this->record instanceof SystemErrorLog) {
                        return;
                    }

                    $next = ! $this->record->is_resolved;
                    app(SystemErrorLoggerService::class)->setResolvedState(
                        ids: [(int) $this->record->getKey()],
                        developer: $developer,
                        resolved: $next,
                    );
                    $this->record->refresh();

                    Notification::make()
                        ->title($next ? 'Error marcado como resuelto' : 'Error reabierto')
                        ->success()
                        ->send();
                }),

            Actions\DeleteAction::make()
                ->label('Eliminar'),
        ];
    }
}
