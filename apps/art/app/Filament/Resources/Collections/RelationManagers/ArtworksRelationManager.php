<?php

namespace Metafori\Art\Filament\Resources\Collections\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Media;

class ArtworksRelationManager extends RelationManager
{
    protected static string $relationship = 'artworks';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('art::ui.resources.artwork.plural_label');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('media'))
            ->recordTitle(fn (Artwork $record): string => \trim(($record->identifier ? "[{$record->identifier}] " : '').($record->title ?? $record->slug)))
            ->reorderable('sort_order')
            ->defaultSort('artwork_collection.sort_order')
            ->columns([
                ImageColumn::make('image')
                    ->label(__('art::ui.fields.image'))
                    ->getStateUsing(function (Artwork $record): ?string {
                        $media = $record->getFirstMedia('images');

                        return $media instanceof Media ? $media->getAdminThumbUrl() : null;
                    })
                    ->square(),
                TextColumn::make('identifier')
                    ->label(__('art::ui.fields.identifier'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('art::ui.fields.title'))
                    ->searchable()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = \strtolower($direction) === 'desc' ? 'desc' : 'asc';

                        return $query->orderByRaw(
                            "COALESCE(NULLIF(artworks.title->>?, ''), NULLIF(artworks.title->>?, '')) {$direction}",
                            [app()->getLocale(), config('app.fallback_locale')],
                        );
                    })
                    ->limit(50),
                TextColumn::make('dating')
                    ->label(__('art::ui.fields.dating')),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['identifier', 'title', 'slug']),
            ])
            ->recordActions([
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
