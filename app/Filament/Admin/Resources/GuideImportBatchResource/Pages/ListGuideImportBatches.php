<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GuideImportBatchResource\Pages;

use App\Filament\Admin\Pages\ImportExternalGuidesPage;
use App\Filament\Admin\Resources\GuideImportBatchResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListGuideImportBatches extends ListRecords
{
    protected static string $resource = GuideImportBatchResource::class;

    /**
     * @return list<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('import_guides')
                ->label('Importar Lote de Guías')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->url(ImportExternalGuidesPage::getUrl()),
        ];
    }
}
