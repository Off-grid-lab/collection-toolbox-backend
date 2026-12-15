<?php

namespace Metafori\Art\Lidice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Metafori\Art\Lidice\Services\ArtworkMediaSynchronizer;
use Metafori\Art\Models\ArtworkImport;

class ImportArtworkMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 3;

    public bool $failOnTimeout = true;

    public function __construct(
        public ?int $importId = null,
        public ?string $directory = null,
    ) {}

    public function handle(ArtworkMediaSynchronizer $synchronizer): int
    {
        $import = $this->importId !== null ? ArtworkImport::findOrFail($this->importId) : null;

        return $synchronizer->dispatchSync($import, $this->directory);
    }
}
