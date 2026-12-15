<?php

namespace Metafori\Art\Lidice\Console\Commands;

use Illuminate\Console\Command;
use Metafori\Art\Lidice\Jobs\ImportArtworkMediaJob;
use Metafori\Art\Lidice\Services\ArtworkMediaSynchronizer;
use Metafori\Art\Models\ArtworkImport;

class ImportArtworkMediaCommand extends Command
{
    protected $signature = 'art:sync-media
        {--import-id= : Associated ArtworkImport record ID}
        {--path= : Override source directory within the disk}
        {--queue : Dispatch as a queued background job}';

    protected $description = 'Synchronize and convert images from the configured source media disk for artworks';

    public function handle(ArtworkMediaSynchronizer $synchronizer): int
    {
        $requestedImportId = $this->option('import-id');
        $importId = $requestedImportId !== null ? (int) $requestedImportId : null;
        $import = $importId !== null ? ArtworkImport::find($importId) : null;
        $directory = $this->option('path');

        if ($importId !== null && $import === null) {
            $this->error('The requested artwork import does not exist.');

            return self::FAILURE;
        }

        if ($this->option('queue')) {
            ImportArtworkMediaJob::dispatch($importId, $directory);
            $this->info('Media sync job has been queued.');

            return self::SUCCESS;
        }

        $this->info('Starting media synchronization...');
        $result = $synchronizer->sync($import, $directory);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Scanned Files', $result['scanned_files']],
                ['Matched Files', $result['matched_files']],
                ['Artworks Updated', $result['artworks_updated']],
                ['Images Imported', $result['images_imported']],
                ['Skipped Existing', $result['skipped_existing']],
                ['Errors', \count($result['errors'])],
            ]
        );

        if ($result['errors'] !== []) {
            $this->warn('Errors encountered:');
            foreach ($result['errors'] as $err) {
                $this->line(" - [{$err['file']}]: {$err['message']}");
            }
        }

        $this->info('Media synchronization complete.');

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
