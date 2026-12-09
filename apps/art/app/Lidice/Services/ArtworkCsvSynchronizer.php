<?php

namespace Metafori\Art\Lidice\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Exceptions\ArtworkImportRowException;
use Metafori\Art\Import\Csv\CsvReader;
use Metafori\Art\Import\Csv\CsvStream;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\ArtworkImportRun;
use Metafori\Art\Services\ArtworkImportProgress;
use Metafori\Art\Services\ArtworkRowPersister;
use Metafori\Art\Support\TranslatableMessage;
use RuntimeException;
use Throwable;

class ArtworkCsvSynchronizer implements ArtworkImporter
{
    /** @var list<string> */
    public const REQUIRED_HEADERS = [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka', 'od', 'do',
    ];

    /** @var array<string, string> */
    private const HEADER_ALIASES = [
        'rozměry (výška x šířka)' => 'rozměry',
    ];

    public const string SLUG_PREFIX = 'CZE:LM.';

    private const string LOCALE = 'cs';

    public function __construct(
        private readonly CsvReader $csvReader,
        private readonly ArtworkCsvRowNormalizer $normalizer,
        private readonly ArtworkRowPersister $persister,
    ) {}

    /** @return list<string> */
    public function validateHeaders(mixed $file, ?string $disk = null): array
    {
        if ($file === null || $file === '') {
            throw new InvalidArgumentException(__('art::ui.validation.no_file_provided'));
        }

        $disk ??= config()->string('filesystems.default', 'local');
        $csv = $this->csvReader->open($file, $disk);

        try {
            return $this->readHeaders($csv);
        } finally {
            $csv->close();
        }
    }

    public function createRun(
        string $path,
        string $originalFileName,
        ?string $disk = null,
        ?bool $deleteMissing = null,
        ?ArtworkImport $import = null,
    ): ArtworkImportRun {
        $disk ??= config()->string('filesystems.default', 'local');
        $this->validateHeaders($path, $disk);

        return (new ArtworkImport)->getConnection()->transaction(function () use ($path, $originalFileName, $disk, $deleteMissing, $import): ArtworkImportRun {
            $targetImport = $import ?? ArtworkImport::query()->firstOrCreate(['file_name' => $originalFileName]);
            $targetImport->update([
                'file_name' => $originalFileName,
                'delete_missing' => $deleteMissing ?? $targetImport->delete_missing ?? false,
            ]);

            return $targetImport->runs()->create([
                'file_name' => $originalFileName,
                'path' => $path,
                'disk' => $disk,
                'delete_missing' => $targetImport->delete_missing,
                'status' => ArtworkImportRunStatus::Queued,
            ]);
        });
    }

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function applyRun(ArtworkImportRun $run): array
    {
        $lock = Cache::lock('artwork-import:'.$run->artwork_import_id, 7500);

        if (! $lock->get()) {
            throw new LockTimeoutException(__('art::ui.validation.run_already_in_progress'));
        }

        try {
            $run->refresh();

            if ($run->status === ArtworkImportRunStatus::Running) {
                throw new RuntimeException(__('art::ui.validation.run_already_in_progress'));
            }

            if (\in_array($run->status, [ArtworkImportRunStatus::Completed, ArtworkImportRunStatus::CompletedWithErrors], true)) {
                throw new RuntimeException(__('art::ui.validation.run_already_completed'));
            }

            return $this->processRun($run);
        } finally {
            $lock->release();
        }
    }

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function apply(ArtworkImport|ArtworkImportRun $record): array
    {
        $run = $record instanceof ArtworkImportRun ? $record : $record->latestRun;

        if ($run === null) {
            throw new RuntimeException(__('art::ui.validation.no_run_available'));
        }

        return $this->applyRun($run);
    }

    public static function slugifyIdentifier(string $identifier): string
    {
        return \str_replace('/', '-', \trim($identifier));
    }

    public function formatSlug(string $identifier, string $prefix = self::SLUG_PREFIX): string
    {
        return $prefix.static::slugifyIdentifier($identifier);
    }

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    private function processRun(ArtworkImportRun $run): array
    {
        $progress = new ArtworkImportProgress($run);
        $progress->start();
        $csv = null;

        try {
            $csv = $this->csvReader->open($run->path, $run->disk);
            $headers = $this->readHeaders($csv);
            $seenSlugs = [];

            while (($values = $csv->readRow()) !== false) {
                if (\array_filter($values, fn (?string $value): bool => \trim((string) $value) !== '') === []) {
                    $progress->skipRow();

                    continue;
                }

                $rowNumber = $progress->nextRow();
                $values = \array_slice(\array_pad($values, \count($headers), null), 0, \count($headers));
                $row = $this->normalizer->normalize(\array_combine($headers, $values));
                $row['slug'] = $this->formatSlug($row['identifier']);
                $errors = $row['errors'];

                if ($row['identifier'] === '') {
                    $errors[] = new TranslatableMessage('art::ui.validation.inventory_number_required');
                } elseif (isset($seenSlugs[$row['slug']])) {
                    $errors[] = new TranslatableMessage('art::ui.validation.inventory_number_duplicated', ['identifier' => $row['identifier']]);
                } else {
                    $seenSlugs[$row['slug']] = true;
                }

                if ($errors !== []) {
                    $artworkId = $row['identifier'] !== ''
                        ? Artwork::query()->where('slug', $row['slug'])->value('id')
                        : null;
                    $progress->failRow($rowNumber, $row['identifier'] ?: null, $artworkId !== null ? (int) $artworkId : null, $errors);

                    continue;
                }

                try {
                    $created = $this->persister->persist($row, $run, self::LOCALE);
                    $progress->saved($created);
                } catch (ArtworkImportRowException $exception) {
                    $progress->failRow($rowNumber, $row['identifier'], $exception->artworkId, [$exception->translatableMessage]);
                } catch (Throwable $exception) {
                    report($exception);
                    $progress->failRow($rowNumber, $row['identifier'], null, [$exception->getMessage()]);
                }
            }

            if ($run->delete_missing && ! $progress->hasFailures() && $seenSlugs !== []) {
                $this->deleteMissing($run, $seenSlugs, $progress);
            }

            return $progress->finish();
        } catch (Throwable $exception) {
            $run->update([
                'status' => ArtworkImportRunStatus::Failed,
                'error' => $exception->getMessage(),
                'finished_at' => now(),
            ]);

            throw $exception;
        } finally {
            $csv?->close();
        }
    }

    /** @param array<string, true> $seenSlugs */
    private function deleteMissing(ArtworkImportRun $run, array $seenSlugs, ArtworkImportProgress $progress): void
    {
        foreach ($run->artworkImport->artworks()->lazyById(250) as $artwork) {
            if (isset($seenSlugs[$artwork->slug])) {
                continue;
            }

            try {
                $artwork->delete();
                $progress->deleted();
            } catch (Throwable $exception) {
                report($exception);
                $progress->failRow(null, $artwork->identifier, $artwork->id, [$exception->getMessage()]);
            }
        }
    }

    /** @return list<string> */
    private function readHeaders(CsvStream $csv): array
    {
        $rawHeaders = $csv->readRow();

        if (! \is_array($rawHeaders)) {
            throw new InvalidArgumentException(__('art::ui.validation.no_header_row'));
        }

        $normalizedHeaders = \array_map(
            fn (?string $header): string => \mb_strtolower(\trim((string) \preg_replace('/^\xEF\xBB\xBF/', '', (string) $header))),
            $rawHeaders,
        );

        foreach (self::HEADER_ALIASES as $alias => $canonical) {
            if (\in_array($alias, $normalizedHeaders, true) && \in_array($canonical, $normalizedHeaders, true)) {
                throw new InvalidArgumentException(__('art::ui.validation.conflicting_csv_columns', [
                    'alias' => $alias,
                    'canonical' => $canonical,
                ]));
            }
        }

        $headers = \array_map(
            fn (string $header): string => self::HEADER_ALIASES[$header] ?? $header,
            $normalizedHeaders,
        );
        $missingHeaders = \array_values(\array_diff(self::REQUIRED_HEADERS, $headers));

        if ($missingHeaders !== []) {
            throw new InvalidArgumentException(__('art::ui.validation.missing_csv_columns', ['columns' => \implode(', ', $missingHeaders)]));
        }

        return $headers;
    }
}
