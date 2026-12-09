<?php

namespace Metafori\Art\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Models\ArtworkImportRun;
use Throwable;

class ProcessArtworkImportRunJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 3;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 90;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public ArtworkImportRun $run,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->run->id;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->run->artwork_import_id))
                ->releaseAfter(60)
                ->expireAfter(90),
        ];
    }

    public function handle(ArtworkImporter $importer): void
    {
        $importer->applyRun($this->run);
    }

    public function failed(?Throwable $exception): void
    {
        $run = $this->run->fresh();

        if ($run !== null && \in_array($run->status, [ArtworkImportRunStatus::Queued, ArtworkImportRunStatus::Running], true)) {
            $run->update([
                'status' => ArtworkImportRunStatus::Failed,
                'error' => $exception?->getMessage() ?? __('art::ui.validation.import_run_failed'),
                'finished_at' => now(),
            ]);
        }
    }
}
