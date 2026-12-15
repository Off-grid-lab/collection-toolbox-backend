<?php

namespace Metafori\Art\Filament\Resources\ArtworkImports\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Filament\Resources\ArtworkImports\ArtworkImportResource;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportForm;
use Metafori\Art\Jobs\ProcessArtworkImportRunJob;
use Metafori\Art\Models\ArtworkImport;
use Throwable;

class ViewArtworkImport extends ViewRecord
{
    protected static string $resource = ArtworkImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')
                ->label(__('art::ui.actions.run_now'))
                ->icon(Heroicon::OutlinedPlay)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (ArtworkImport $record): bool => (bool) $record->latestRun && ! \in_array($record->latestRun->status, [
                    ArtworkImportRunStatus::Queued,
                    ArtworkImportRunStatus::Running,
                ], true))
                ->action(function (ArtworkImport $record): void {
                    $latestRun = $record->latestRun;

                    if ($latestRun === null) {
                        return;
                    }

                    $importer = app(ArtworkImporter::class);

                    try {
                        $run = $importer->createRun(
                            path: $latestRun->path,
                            originalFileName: $record->file_name,
                            disk: $latestRun->disk,
                            deleteMissing: (bool) $record->delete_missing,
                            import: $record,
                            storageDirectory: $record->storage_directory,
                        );
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    ProcessArtworkImportRunJob::dispatch($run)->afterCommit();
                    $record->unsetRelation('latestRun');

                    Notification::make()
                        ->title(__('art::ui.notifications.run_queued'))
                        ->body(__('art::ui.notifications.run_queued_body'))
                        ->success()
                        ->send();
                }),
            ArtworkImportForm::editAction(),
            DeleteAction::make()
                ->successRedirectUrl(ArtworkImportResource::getUrl('index')),
        ];
    }
}
