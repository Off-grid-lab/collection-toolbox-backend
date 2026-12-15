<?php

namespace Metafori\Art\Filament\Resources\Artworks\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\Collection;
use Metafori\Art\Models\Media;

class ArtworksTable
{
    public static function configure(Table $table): Table
    {
        return $table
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
                TextColumn::make('authors')
                    ->label(__('art::ui.fields.authors'))
                    ->getStateUsing(fn (Artwork $record): array => $record->authors
                        ->map(fn (ArtworkAuthor $author): ?string => $author->person !== null ? (string) $author->person : $author->label)
                        ->filter()
                        ->values()
                        ->all()
                    )
                    ->listWithLineBreaks(),
                TextColumn::make('dating')
                    ->label(__('art::ui.fields.dating'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('work_types')
                    ->label(__('art::ui.fields.work_types'))
                    ->badge()
                    ->toggleable(),
                TextColumn::make('collections.title')
                    ->label(__('art::ui.fields.collections'))
                    ->badge()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('art::ui.fields.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('art::ui.fields.updated_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('collections')
                    ->label(__('art::ui.fields.collections'))
                    ->relationship('collections', 'title')
                    ->getOptionLabelFromRecordUsing(fn (Collection $record): string => (string) $record)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('acquisition_method')
                    ->label(__('art::ui.fields.acquisition_method'))
                    ->options(AcquisitionMethod::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
