<?php

namespace Metafori\Art\Services;

use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Models\ArtworkImportRun;
use Metafori\Art\Support\TranslatableMessage;

class ArtworkImportProgress
{
    /** @var array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    private array $counts = ['rows' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0, 'failed' => 0];

    private TranslatableMessage|string|null $firstError = null;

    private float $lastUpdateAt = 0;

    public function __construct(private readonly ArtworkImportRun $run) {}

    public function start(): void
    {
        $this->run->errors()->delete();
        $this->run->update([
            'status' => ArtworkImportRunStatus::Running,
            'started_at' => now(),
            'finished_at' => null,
            'error' => null,
            'result' => $this->counts,
        ]);
    }

    public function nextRow(): int
    {
        return ++$this->counts['rows'] + 1;
    }

    public function saved(bool $created): void
    {
        $this->counts[$created ? 'created' : 'updated']++;
        $this->update();
    }

    public function deleted(): void
    {
        $this->counts['deleted']++;
        $this->update();
    }

    /** @param list<TranslatableMessage|string> $messages */
    public function failRow(?int $row, ?string $identifier, ?int $artworkId, array $messages): void
    {
        $this->counts['failed']++;

        foreach ($messages as $message) {
            $this->firstError ??= $message;
            $this->run->errors()->create([
                'row' => $row,
                'identifier' => $identifier,
                'artwork_id' => $artworkId,
                'message' => $message,
            ]);
        }

        $this->update();
    }

    public function hasFailures(): bool
    {
        return $this->counts['failed'] > 0;
    }

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function finish(): array
    {
        $status = ArtworkImportRunStatus::Completed;

        if ($this->hasFailures()) {
            $status = ($this->counts['created'] + $this->counts['updated'] + $this->counts['deleted']) > 0
                ? ArtworkImportRunStatus::CompletedWithErrors
                : ArtworkImportRunStatus::Failed;
        }

        $this->run->update([
            'status' => $status,
            'result' => $this->counts,
            'error' => $this->firstError,
            'finished_at' => now(),
        ]);

        return $this->counts;
    }

    private function update(): void
    {
        $now = \microtime(true);

        if (($now - $this->lastUpdateAt) < 0.25) {
            return;
        }

        $this->lastUpdateAt = $now;
        $this->run->update(['result' => $this->counts]);
    }
}
