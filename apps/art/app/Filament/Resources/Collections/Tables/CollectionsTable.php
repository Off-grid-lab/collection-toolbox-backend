<?php

namespace Metafori\Art\Filament\Resources\Collections\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Metafori\Art\Models\CollectionCategory;

class CollectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('art::ui.fields.title'))
                    ->searchable()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = \strtolower($direction) === 'desc' ? 'desc' : 'asc';

                        return $query->orderByRaw(
                            "COALESCE(NULLIF(collections.title->>?, ''), NULLIF(collections.title->>?, '')) {$direction}",
                            [app()->getLocale(), config('app.fallback_locale')],
                        );
                    })
                    ->limit(50),
                TextColumn::make('category.title')
                    ->label(__('art::ui.fields.category'))
                    ->badge()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = \strtolower($direction) === 'desc' ? 'desc' : 'asc';

                        return $query->orderBy(
                            CollectionCategory::query()
                                ->selectRaw(
                                    "COALESCE(NULLIF(title->>?, ''), NULLIF(title->>?, ''))",
                                    [app()->getLocale(), config('app.fallback_locale')],
                                )
                                ->whereColumn('collection_categories.id', 'collections.collection_category_id')
                                ->limit(1),
                            $direction,
                        );
                    }),
                TextColumn::make('author')
                    ->label(__('art::ui.fields.author'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('artworks_count')
                    ->label(__('art::ui.fields.artworks_count'))
                    ->counts('artworks')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('is_featured')
                    ->label(__('art::ui.fields.is_featured'))
                    ->boolean()
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label(__('art::ui.fields.published_at'))
                    ->dateTime()
                    ->placeholder(__('art::ui.placeholders.unpublished'))
                    ->sortable(),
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
                SelectFilter::make('collection_category_id')
                    ->label(__('art::ui.fields.category'))
                    ->relationship('category', 'title')
                    ->getOptionLabelFromRecordUsing(fn (CollectionCategory $record): string => $record->title ?? '')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_featured')
                    ->label(__('art::ui.fields.is_featured')),
                TernaryFilter::make('published')
                    ->label(__('art::ui.fields.published'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('published_at')->where('published_at', '<=', now()),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereNull('published_at')->orWhere('published_at', '>', now())),
                        blank: fn (Builder $query): Builder => $query,
                    ),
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
