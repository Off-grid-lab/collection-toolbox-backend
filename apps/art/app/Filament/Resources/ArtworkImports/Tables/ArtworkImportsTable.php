<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportForm;
use Metafori\Art\Models\ArtworkImportRun;

class ArtworkImportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll(fn (): ?string => ArtworkImportRun::whereIn('status', [ArtworkImportRunStatus::Running, ArtworkImportRunStatus::Queued])->exists() ? '3s' : null)
            ->columns([
                TextColumn::make('file_name')
                    ->label(__('art::ui.fields.file_name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('artworks_count')
                    ->counts('artworks')
                    ->label(__('art::ui.relation_managers.artworks.title'))
                    ->sortable(),
                TextColumn::make('latestRun.status')
                    ->label(__('art::ui.fields.status'))
                    ->badge()
                    ->placeholder('-'),
                TextColumn::make('latestRun.result.created')
                    ->label(__('art::ui.fields.created'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('latestRun.result.updated')
                    ->label(__('art::ui.fields.updated'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('latestRun.result.deleted')
                    ->label(__('art::ui.fields.deleted'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('latestRun.result.failed')
                    ->label(__('art::ui.fields.errors'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('latestRun.finished_at')
                    ->label(__('art::ui.fields.finished_at'))
                    ->dateTime()
                    ->placeholder('-'),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                ArtworkImportForm::editAction(),
            ]);
    }
}
