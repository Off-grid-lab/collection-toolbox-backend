<?php

namespace Metafori\Art\Lidice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Metafori\Art\Enums\ArtworkMediaImportStatus;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Services\ArtworkMediaWriter;
use Throwable;

class SyncArtworkMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 3;

    public bool $failOnTimeout = true;

    /**
     * @param  array{disk: string, path: string, name: string, extension: string, size?: int, last_modified?: int}  $file
     */
    public function __construct(
        public int $artworkId,
        public array $file,
    ) {}

    public function handle(ArtworkMediaWriter $mediaWriter): void
    {
        $artwork = Artwork::query()->with('media')->find($this->artworkId);

        if ($artwork === null) {
            return;
        }

        $artwork->updateQuietly([
            'media_import_status' => ArtworkMediaImportStatus::Running,
            'media_import_error' => null,
        ]);

        try {
            $mediaWriter->syncArtwork($artwork, $this->file);

            $artwork->updateQuietly([
                'media_import_status' => ArtworkMediaImportStatus::Completed,
                'media_import_error' => null,
            ]);
        } catch (Throwable $exception) {
            $artwork->updateQuietly([
                'media_import_status' => ArtworkMediaImportStatus::Failed,
                'media_import_error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Artwork::query()
            ->whereKey($this->artworkId)
            ->update([
                'media_import_status' => ArtworkMediaImportStatus::Failed,
                'media_import_error' => $exception?->getMessage(),
            ]);
    }
}
