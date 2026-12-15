<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Filament\Components\RunErrorsTable;
use Metafori\Art\Models\ArtworkImport;

class ArtworkImportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('art::ui.sections.import'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('file_name')->label(__('art::ui.fields.file_name')),
                        TextEntry::make('storage_directory')->label(__('art::ui.fields.storage_directory'))->placeholder('/'),
                        IconEntry::make('delete_missing')->label(__('art::ui.fields.delete_missing'))->boolean(),
                    ]),
                Section::make(__('art::ui.sections.latest_run_summary'))
                    ->columns(6)
                    ->poll(fn (ArtworkImport $record): ?string => in_array($record->latestRun?->status, [ArtworkImportRunStatus::Completed, ArtworkImportRunStatus::CompletedWithErrors, ArtworkImportRunStatus::Failed], true) ? null : '2s')
                    ->visible(fn (ArtworkImport $record): bool => $record->latestRun !== null)
                    ->schema([
                        TextEntry::make('latestRun.status')
                            ->label(__('art::ui.fields.status'))
                            ->badge(),
                        TextEntry::make('latestRun.result.rows')->label(__('art::ui.fields.rows'))->numeric()->placeholder('0'),
                        TextEntry::make('latestRun.result.created')
                            ->label(__('art::ui.fields.created'))
                            ->numeric()
                            ->color('success')
                            ->placeholder('0'),
                        TextEntry::make('latestRun.result.updated')
                            ->label(__('art::ui.fields.updated'))
                            ->numeric()
                            ->color('info')
                            ->placeholder('0'),
                        TextEntry::make('latestRun.result.deleted')
                            ->label(__('art::ui.fields.deleted'))
                            ->numeric()
                            ->color('danger')
                            ->placeholder('0'),
                        TextEntry::make('latestRun.result.failed')
                            ->label(__('art::ui.fields.errors'))
                            ->numeric()
                            ->color('danger')
                            ->placeholder('0'),
                    ]),
                Section::make(__('art::ui.sections.latest_run_errors'))
                    ->poll(fn (ArtworkImport $record): ?string => in_array($record->latestRun?->status, [ArtworkImportRunStatus::Completed, ArtworkImportRunStatus::CompletedWithErrors, ArtworkImportRunStatus::Failed], true) ? null : '2s')
                    ->schema([
                        Livewire::make(RunErrorsTable::class, fn (ArtworkImport $record): array => [
                            'record' => $record->latestRun,
                        ])->key(fn (ArtworkImport $record): string => 'latest-run-errors-'.($record->latestRun?->getKey() ?? 'none')),
                    ])
                    ->visible(fn (ArtworkImport $record): bool => (bool) $record->latestRun?->errors()->exists()),
            ]);
    }
}
