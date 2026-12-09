<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Metafori\Art\Filament\Resources\ArtworkImports\ArtworkImportResource;

class ListArtworkImports extends ListRecords
{
    protected static string $resource = ArtworkImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('art::ui.actions.upload'))
                ->icon(Heroicon::OutlinedArrowUpTray),
        ];
    }
}
