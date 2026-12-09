<?php

namespace Metafori\Art\Filament\Resources\Collections;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Metafori\Art\Filament\Resources\Collections\Pages\CreateCollection;
use Metafori\Art\Filament\Resources\Collections\Pages\EditCollection;
use Metafori\Art\Filament\Resources\Collections\Pages\ListCollections;
use Metafori\Art\Filament\Resources\Collections\RelationManagers\ArtworksRelationManager;
use Metafori\Art\Filament\Resources\Collections\Schemas\CollectionForm;
use Metafori\Art\Filament\Resources\Collections\Tables\CollectionsTable;
use Metafori\Art\Models\Collection;

class CollectionResource extends Resource
{
    protected static ?string $model = Collection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('art::ui.resources.collection.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('art::ui.resources.collection.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('art::ui.resources.collection.navigation_label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('category');
    }

    public static function form(Schema $schema): Schema
    {
        return CollectionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CollectionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ArtworksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCollections::route('/'),
            'create' => CreateCollection::route('/create'),
            'edit' => EditCollection::route('/{record}/edit'),
        ];
    }
}
