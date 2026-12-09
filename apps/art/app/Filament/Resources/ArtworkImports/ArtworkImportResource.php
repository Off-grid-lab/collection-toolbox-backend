<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\CreateArtworkImport;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\ListArtworkImports;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\ViewArtworkImport;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\ArtworksRelationManager;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\RunsRelationManager;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportForm;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportInfolist;
use Metafori\Art\Filament\Resources\ArtworkImports\Tables\ArtworkImportsTable;
use Metafori\Art\Models\ArtworkImport;

class ArtworkImportResource extends Resource
{
    protected static ?string $model = ArtworkImport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static ?string $recordTitleAttribute = 'file_name';

    public static function getModelLabel(): string
    {
        return __('art::ui.resources.artwork_import.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('art::ui.resources.artwork_import.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('art::ui.resources.artwork_import.navigation_label');
    }

    public static function form(Schema $schema): Schema
    {
        return ArtworkImportForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ArtworkImportInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ArtworkImportsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RunsRelationManager::class,
            ArtworksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArtworkImports::route('/'),
            'create' => CreateArtworkImport::route('/create'),
            'view' => ViewArtworkImport::route('/{record}'),
        ];
    }
}
