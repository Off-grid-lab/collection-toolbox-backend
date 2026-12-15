<?php

namespace Metafori\Art\Lidice\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Metafori\Art\Models\Artwork;
use Throwable;

class DownloadArtworkPreviewsCommand extends Command
{
    protected $signature = 'art:download-previews
        {--base-url=https://admin.sbirky-umeni.cz/dielo/nahlad : Base preview URL}
        {--size=800 : Preview width in pixels}
        {--disk= : Override destination media disk (defaults to media-library.disk_name)}
        {--batch=15 : Number of concurrent HTTP requests per batch}
        {--force : Re-download even for artworks that already have media}';

    protected $description = 'Download preview images by artwork slug and attach them to the images media collection';

    public function handle(): int
    {
        $baseUrl = \rtrim((string) $this->option('base-url'), '/');
        $size = (string) $this->option('size');
        $disk = (string) ($this->option('disk') ?: config('media-library.disk_name', 'local'));
        $batchSize = \max(1, (int) $this->option('batch'));
        $force = (bool) $this->option('force');

        $query = Artwork::query();

        if (! $force) {
            $query->whereDoesntHave('media', fn (Builder $mediaQuery) => $mediaQuery->where('collection_name', 'images'));
        }

        $total = $query->count();

        if ($total === 0) {
            $this->info('No artworks to process.');

            return self::SUCCESS;
        }

        $this->info("Downloading previews for {$total} artworks (disk: {$disk}, batch: {$batchSize})...");

        $tmpDir = \sys_get_temp_dir().'/art-preview-download-'.\uniqid('', true);
        \mkdir($tmpDir, 0777, true);

        $stats = [
            'processed' => 0,
            'imported' => 0,
            'not_found' => 0,
            'failed' => 0,
        ];
        $failures = [];

        $progressBar = $this->output->createProgressBar($total);
        $progressBar->start();

        try {
            $query->orderBy('id')->chunkById($batchSize, function ($artworks) use ($baseUrl, $size, $disk, $force, $tmpDir, &$stats, &$failures, $progressBar): void {
                /** @var array<int, Artwork> $byId */
                $byId = [];
                foreach ($artworks as $artwork) {
                    $byId[$artwork->id] = $artwork;
                }

                $responses = Http::pool(function (Pool $pool) use ($byId, $baseUrl, $size): void {
                    foreach ($byId as $id => $artwork) {
                        $url = $baseUrl.'/'.\rawurlencode($artwork->slug).'/'.$size;
                        $pool->as((string) $id)
                            ->timeout(20)
                            ->retry(2, 500, throw: false)
                            ->get($url);
                    }
                });

                foreach ($byId as $id => $artwork) {
                    $stats['processed']++;
                    $response = $responses[(string) $id] ?? null;

                    if (! $response instanceof Response) {
                        $stats['failed']++;
                        $failures[] = "{$artwork->slug}: ".($response instanceof Throwable ? $response->getMessage() : 'unknown error');
                        $progressBar->advance();

                        continue;
                    }

                    if ($response->status() === 404) {
                        $stats['not_found']++;
                        $progressBar->advance();

                        continue;
                    }

                    if (! $response->successful()) {
                        $stats['failed']++;
                        $failures[] = "{$artwork->slug}: HTTP {$response->status()}";
                        $progressBar->advance();

                        continue;
                    }

                    $contentType = \strtolower(\trim(\explode(';', (string) $response->header('Content-Type'))[0]));
                    if (! \str_starts_with($contentType, 'image/')) {
                        $stats['not_found']++;
                        $progressBar->advance();

                        continue;
                    }

                    $body = $response->body();
                    if ($body === '') {
                        $stats['not_found']++;
                        $progressBar->advance();

                        continue;
                    }

                    $ext = match ($contentType) {
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        'image/gif' => 'gif',
                        default => 'jpg',
                    };

                    $safeBase = \preg_replace('/[^A-Za-z0-9._-]+/u', '_', $artwork->slug) ?: (string) $artwork->id;
                    $fileName = "{$safeBase}.{$ext}";
                    $tmpPath = $tmpDir.'/'.$id.'_'.$fileName;

                    try {
                        \file_put_contents($tmpPath, $body);

                        if ($force) {
                            $artwork->clearMediaCollection('images');
                        }

                        $artwork->addMedia($tmpPath)
                            ->usingFileName($fileName)
                            ->usingName($artwork->identifier ?: $artwork->slug)
                            ->toMediaCollection('images', $disk);

                        $stats['imported']++;
                    } catch (Throwable $exception) {
                        $stats['failed']++;
                        $failures[] = "{$artwork->slug}: {$exception->getMessage()}";
                    } finally {
                        if (\is_file($tmpPath)) {
                            @\unlink($tmpPath);
                        }
                    }

                    $progressBar->advance();
                }
            });
        } finally {
            File::deleteDirectory($tmpDir);
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Processed', $stats['processed']],
                ['Imported', $stats['imported']],
                ['Not Found / Non-image', $stats['not_found']],
                ['Failed', $stats['failed']],
            ],
        );

        if ($failures !== []) {
            $this->warn('Failures (showing up to 20):');
            foreach (\array_slice($failures, 0, 20) as $failure) {
                $this->line(" - {$failure}");
            }
        }

        return $stats['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
