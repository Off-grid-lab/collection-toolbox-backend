<?php

namespace Metafori\Art\Jobs;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Models\ArtworkImportRun;
use Throwable;

class ProcessArtworkImportRunJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 7200;

    public int $tries = 0;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 7500;

    private CarbonImmutable $retryDeadline;

    public function __construct(
        public int|string $runId,
    ) {
        $this->retryDeadline = CarbonImmutable::now()->addDay();
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->retryDeadline;
    }

    public function uniqueId(): string
    {
        return 'artwork_import_run:'.$this->runId;
    }

    public function handle(ArtworkImporter $importer): void
    {
        $run = ArtworkImportRun::find($this->runId);

        if ($run !== null) {
            try {
                $importer->applyRun($run);
            } catch (LockTimeoutException) {
                $this->release(60);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        $run = ArtworkImportRun::find($this->runId);

        if ($run !== null && \in_array($run->status, [ArtworkImportRunStatus::Queued, ArtworkImportRunStatus::Running], true)) {
            if ($run->status === ArtworkImportRunStatus::Running) {
                Cache::lock('artwork-import:'.$run->artwork_import_id)->forceRelease();
            }

            $run->update([
                'status' => ArtworkImportRunStatus::Failed,
                'error' => $exception?->getMessage() ?? __('art::ui.validation.import_run_failed'),
                'finished_at' => now(),
            ]);
        }
    }
}
