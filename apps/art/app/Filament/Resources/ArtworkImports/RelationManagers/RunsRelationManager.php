<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Filament\Components\RunErrorsTable;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\ArtworkImportRun;

class RunsRelationManager extends RelationManager
{
    protected static string $relationship = 'runs';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('art::ui.fields.runs');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultSort('id', 'desc')
            ->poll(function (): ?string {
                $owner = $this->getOwnerRecord();

                return $owner instanceof ArtworkImport
                    && $owner->runs()->whereIn('status', [ArtworkImportRunStatus::Queued, ArtworkImportRunStatus::Running])->exists()
                    ? '2s'
                    : null;
            })
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('art::ui.fields.status'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('result.rows')
                    ->label(__('art::ui.fields.rows'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('result.created')
                    ->label(__('art::ui.fields.created'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('result.updated')
                    ->label(__('art::ui.fields.updated'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('result.deleted')
                    ->label(__('art::ui.fields.deleted'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('result.failed')
                    ->label(__('art::ui.fields.errors'))
                    ->numeric()
                    ->placeholder('0'),
                TextColumn::make('started_at')
                    ->label(__('art::ui.fields.started_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('finished_at')
                    ->label(__('art::ui.fields.finished_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->schema([
                        Section::make(__('art::ui.sections.synchronization'))
                            ->columns(3)
                            ->schema([
                                TextEntry::make('file_name')->label(__('art::ui.fields.file_name')),
                                TextEntry::make('storage_directory')->label(__('art::ui.fields.storage_directory'))->placeholder('/'),
                                IconEntry::make('delete_missing')->label(__('art::ui.fields.delete_missing'))->boolean(),
                            ]),
                        Section::make(__('art::ui.fields.status'))
                            ->columns(3)
                            ->schema([
                                TextEntry::make('status')->badge(),
                                TextEntry::make('started_at')->dateTime()->placeholder('-'),
                                TextEntry::make('finished_at')->dateTime()->placeholder('-'),
                            ]),
                        Section::make(__('art::ui.sections.summary'))
                            ->columns(5)
                            ->schema([
                                TextEntry::make('result.rows')->label(__('art::ui.fields.rows'))->numeric()->placeholder('0'),
                                TextEntry::make('result.created')
                                    ->label(__('art::ui.fields.created'))
                                    ->numeric()
                                    ->color('success')
                                    ->placeholder('0'),
                                TextEntry::make('result.updated')
                                    ->label(__('art::ui.fields.updated'))
                                    ->numeric()
                                    ->color('info')
                                    ->placeholder('0'),
                                TextEntry::make('result.deleted')
                                    ->label(__('art::ui.fields.deleted'))
                                    ->numeric()
                                    ->color('danger')
                                    ->placeholder('0'),
                                TextEntry::make('result.failed')
                                    ->label(__('art::ui.fields.errors'))
                                    ->numeric()
                                    ->color('danger')
                                    ->placeholder('0'),
                            ]),
                        Section::make(__('art::ui.sections.errors'))
                            ->schema([
                                Livewire::make(RunErrorsTable::class, fn (ArtworkImportRun $record): array => [
                                    'record' => $record,
                                ])->key(fn (ArtworkImportRun $record): string => 'run-errors-'.$record->getKey()),
                            ])
                            ->visible(fn (ArtworkImportRun $record): bool => $record->errors()->exists()),
                    ])
                    ->modalWidth('5xl'),
            ]);
    }
}
