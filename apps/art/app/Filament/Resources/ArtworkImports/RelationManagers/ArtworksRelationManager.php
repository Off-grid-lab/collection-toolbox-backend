<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers;

use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Filament\Resources\Artworks\ArtworkResource;
use Metafori\Art\Models\Artwork;

class ArtworksRelationManager extends RelationManager
{
    protected static string $relationship = 'artworks';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('art::ui.relation_managers.artworks.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('identifier')
            ->defaultSort('identifier', 'asc')
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([10, 25, 50, 100])
            ->recordUrl(fn (Artwork $record): string => ArtworkResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('identifier')
                    ->label(__('art::ui.fields.identifier'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('art::ui.fields.title'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('dating')
                    ->label(__('art::ui.fields.dating'))
                    ->placeholder('-'),
                TextColumn::make('acquisition_method')
                    ->label(__('art::ui.fields.acquisition_method'))
                    ->badge(),
            ])
            ->recordActions([
                EditAction::make()
                    ->url(fn (Artwork $record): string => ArtworkResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
