<?php

namespace Metafori\Art\Lidice\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;
use Metafori\Art\Enums\ArtworkMediaImportStatus;
use Metafori\Art\Lidice\Jobs\SyncArtworkMediaJob;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Services\ArtworkMediaWriter;
use Throwable;

class ArtworkMediaSynchronizer
{
    public function __construct(private readonly ArtworkMediaWriter $mediaWriter) {}

    /**
     * @return array{scanned_files: int, matched_files: int, artworks_updated: int, images_imported: int, skipped_existing: int, errors: list<array{file: string, message: string}>}
     */
    public function sync(?ArtworkImport $import = null, ?string $directory = null): array
    {
        $diskName = (string) config('art.media_inbox_disk', 'media-inbox');
        $targetDirectory = \trim((string) ($directory ?? $import->storage_directory ?? ''), '/\\');

        $summary = [
            'scanned_files' => 0,
            'matched_files' => 0,
            'artworks_updated' => 0,
            'images_imported' => 0,
            'skipped_existing' => 0,
            'errors' => [],
        ];

        if (! $this->directoryExists($diskName, $targetDirectory)) {
            $missingTarget = $targetDirectory !== '' ? $targetDirectory : $diskName;
            $summary['errors'][] = ['file' => $missingTarget, 'message' => "Media directory does not exist: {$missingTarget}"];
        } else {
            $fileIndex = $this->buildFileIndex($targetDirectory);
            $summary['scanned_files'] = \array_sum(\array_map(\count(...), $fileIndex));
            $query = Artwork::query()->with('media');

            if ($import !== null) {
                $query->whereBelongsTo($import, 'artworkImport');
            }

            foreach ($query->lazyById(200) as $artwork) {
                $file = $this->findFileForIdentifier((string) $artwork->identifier, $fileIndex);

                if ($file === null) {
                    continue;
                }

                $summary['matched_files']++;

                try {
                    $artwork->updateQuietly([
                        'media_import_status' => ArtworkMediaImportStatus::Running,
                        'media_import_error' => null,
                    ]);

                    $result = $this->mediaWriter->syncArtwork($artwork, $file);

                    $artwork->updateQuietly([
                        'media_import_status' => ArtworkMediaImportStatus::Completed,
                        'media_import_error' => null,
                    ]);

                    if ($result === 'imported') {
                        $summary['images_imported']++;
                        $summary['artworks_updated']++;
                    } else {
                        $summary['skipped_existing']++;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    $artwork->updateQuietly([
                        'media_import_status' => ArtworkMediaImportStatus::Failed,
                        'media_import_error' => $exception->getMessage(),
                    ]);
                    $summary['errors'][] = ['file' => $file['name'], 'message' => $exception->getMessage()];
                }
            }
        }

        $import?->latestRun?->update(['media_summary' => $summary]);

        return $summary;
    }

    public function dispatchSync(?ArtworkImport $import = null, ?string $directory = null): int
    {
        $diskName = (string) config('art.media_inbox_disk', 'media-inbox');
        $targetDirectory = \trim((string) ($directory ?? $import->storage_directory ?? ''), '/\\');

        if (! $this->directoryExists($diskName, $targetDirectory)) {
            $clearQuery = Artwork::query()->where('media_import_status', ArtworkMediaImportStatus::Pending);

            if ($import !== null) {
                $clearQuery->whereBelongsTo($import, 'artworkImport');
            }

            $clearQuery->update([
                'media_import_status' => null,
                'media_import_error' => null,
            ]);

            return 0;
        }

        $fileIndex = $this->buildFileIndex($targetDirectory);
        $query = Artwork::query()->with('media');

        if ($import !== null) {
            $query->whereBelongsTo($import, 'artworkImport');
        }

        $dispatched = 0;

        foreach ($query->lazyById(200) as $artwork) {
            $file = $this->findFileForIdentifier((string) $artwork->identifier, $fileIndex);

            if ($file === null) {
                if ($artwork->media_import_status === ArtworkMediaImportStatus::Pending) {
                    $artwork->updateQuietly([
                        'media_import_status' => null,
                        'media_import_error' => null,
                    ]);
                }

                continue;
            }

            if ($this->mediaWriter->isUpToDate($artwork, $file)) {
                if ($artwork->media_import_status !== ArtworkMediaImportStatus::Completed || $artwork->media_import_error !== null) {
                    $artwork->updateQuietly([
                        'media_import_status' => ArtworkMediaImportStatus::Completed,
                        'media_import_error' => null,
                    ]);
                }

                continue;
            }

            $artwork->updateQuietly([
                'media_import_status' => ArtworkMediaImportStatus::Pending,
                'media_import_error' => null,
            ]);

            SyncArtworkMediaJob::dispatch($artwork->getKey(), $file);
            $dispatched++;
        }

        return $dispatched;
    }

    /**
     * @return array<string, list<array{disk: string, path: string, name: string, extension: string, size: int, last_modified: int}>>
     */
    public function buildFileIndex(?string $directory = null): array
    {
        $diskName = (string) config('art.media_inbox_disk', 'media-inbox');
        $targetDirectory = \trim((string) ($directory ?? ''), '/\\');

        if (! $this->directoryExists($diskName, $targetDirectory)) {
            return [];
        }

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($diskName);
        $extensions = config('art.supported_extensions', ['jp2', 'tif', 'tiff', 'jpg', 'jpeg', 'png', 'webp']);
        $fileIndex = [];

        foreach ($storage->getDriver()->listContents($targetDirectory, true) as $item) {
            if (! $item instanceof FileAttributes) {
                continue;
            }

            $normalizedPath = \str_replace('\\', '/', $item->path());
            $extension = \mb_strtolower(\pathinfo($normalizedPath, PATHINFO_EXTENSION));

            if (! \in_array($extension, $extensions, true)) {
                continue;
            }

            $filename = \basename($normalizedPath);
            $stem = \pathinfo($filename, PATHINFO_FILENAME);
            $key = $this->normalizeLookupKey($stem);
            $fileIndex[$key][] = [
                'disk' => $diskName,
                'path' => $normalizedPath,
                'name' => $filename,
                'extension' => $extension,
                'size' => $item->fileSize() ?? $storage->size($normalizedPath),
                'last_modified' => $item->lastModified() ?? $storage->lastModified($normalizedPath),
            ];
        }

        return $fileIndex;
    }

    /**
     * @param  array<string, list<array{disk: string, path: string, name: string, extension: string, size: int, last_modified: int}>>  $fileIndex
     * @return array{disk: string, path: string, name: string, extension: string, size: int, last_modified: int}|null
     */
    public function findFileForIdentifier(string $identifier, array $fileIndex): ?array
    {
        if ($identifier === '') {
            return null;
        }

        $key = $this->normalizeLookupKey($identifier);
        $matches = $fileIndex[$key] ?? [];

        if ($matches === []) {
            return null;
        }

        $extensions = config('art.supported_extensions', ['jp2', 'tif', 'tiff', 'jpg', 'jpeg', 'png', 'webp']);
        \usort($matches, fn (array $first, array $second): int => (\array_search($first['extension'], $extensions, true) <=> \array_search($second['extension'], $extensions, true))
            ?: \strcmp($first['path'], $second['path']));

        return $matches[0];
    }

    private function normalizeLookupKey(string $value): string
    {
        return \str_replace(['´', '’', '′'], "'", ArtworkCsvSynchronizer::slugifyIdentifier($value));
    }

    private function directoryExists(string $diskName, string $directory): bool
    {
        $storage = Storage::disk($diskName);

        if ($directory !== '') {
            return $storage->directoryExists($directory);
        }

        if (config("filesystems.disks.{$diskName}.driver") === 'local') {
            return File::isDirectory($storage->path(''));
        }

        return true;
    }
}
