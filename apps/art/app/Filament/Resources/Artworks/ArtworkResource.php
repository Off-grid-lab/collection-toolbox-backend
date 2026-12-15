<?php

namespace Metafori\Art\Filament\Resources\Artworks;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Metafori\Art\Filament\Resources\Artworks\Pages\CreateArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\EditArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\ListArtworks;
use Metafori\Art\Filament\Resources\Artworks\RelationManagers\MediaRelationManager;
use Metafori\Art\Filament\Resources\Artworks\Schemas\ArtworkForm;
use Metafori\Art\Filament\Resources\Artworks\Tables\ArtworksTable;
use Metafori\Art\Models\Artwork;

class ArtworkResource extends Resource
{
    protected static ?string $model = Artwork::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('art::ui.resources.artwork.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('art::ui.resources.artwork.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('art::ui.resources.artwork.navigation_label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['authors.person', 'collections', 'media']);
    }

    public static function form(Schema $schema): Schema
    {
        return ArtworkForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ArtworksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            'media' => MediaRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArtworks::route('/'),
            'create' => CreateArtwork::route('/create'),
            'edit' => EditArtwork::route('/{record}/edit'),
        ];
    }
}
