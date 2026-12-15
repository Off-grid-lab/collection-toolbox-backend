<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers;

use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Enums\ArtworkMediaImportStatus;
use Metafori\Art\Filament\Resources\Artworks\ArtworkResource;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\Media;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('media'))
            ->poll(function (): ?string {
                $import = $this->getOwnerRecord();

                if (! $import instanceof ArtworkImport) {
                    return null;
                }

                $hasActiveMediaImport = $import->artworks()
                    ->whereIn('media_import_status', [
                        ArtworkMediaImportStatus::Pending,
                        ArtworkMediaImportStatus::Running,
                    ])
                    ->exists();

                return $hasActiveMediaImport ? '3s' : null;
            })
            ->recordTitleAttribute('identifier')
            ->defaultSort('identifier', 'asc')
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([10, 25, 50, 100])
            ->recordUrl(fn (Artwork $record): string => ArtworkResource::getUrl('edit', ['record' => $record]))
            ->columns([
                ImageColumn::make('media')
                    ->label(__('art::ui.fields.preview'))
                    ->state(fn (Artwork $record): array => $record->media
                        ->map(fn (SpatieMedia $m): ?string => $m instanceof Media ? $m->getAdminThumbUrl() : null)
                        ->filter()
                        ->values()
                        ->all()
                    )
                    ->stacked()
                    ->limit(3)
                    ->limitedRemainingText()
                    ->circular(),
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
                TextColumn::make('media_import_status')
                    ->label(__('art::ui.fields.media_import_status'))
                    ->badge()
                    ->tooltip(fn (Artwork $record): ?string => $record->media_import_error)
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('acquisition_method')
                    ->label(__('art::ui.fields.acquisition_method'))
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('media_import_status')
                    ->label(__('art::ui.fields.media_import_status'))
                    ->options(ArtworkMediaImportStatus::class),
            ])
            ->recordActions([
                EditAction::make()
                    ->url(fn (Artwork $record): string => ArtworkResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
