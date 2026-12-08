<?php

namespace Metafori\Art\Filament\Resources\Artworks\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Metafori\Art\Filament\Resources\Artworks\ArtworkResource;

class ListArtworks extends ListRecords
{
    protected static string $resource = ArtworkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
