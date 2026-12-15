<?php

namespace Metafori\Art\Services;

use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Metafori\Art\Models\Artwork;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class ArtworkMediaWriter
{
    public function __construct(
        private readonly PyramidalImageNormalizer $normalizer,
    ) {}

    /**
     * @param  array{disk: string, path: string, name: string, extension: string, size?: int, last_modified?: int}  $file
     */
    public function isUpToDate(Artwork $artwork, array $file): bool
    {
        $storage = Storage::disk($file['disk']);
        $size = $file['size'] ?? $storage->size($file['path']);
        $lastModified = $file['last_modified'] ?? $storage->lastModified($file['path']);
        $images = $artwork->relationLoaded('media')
            ? $artwork->media->where('collection_name', 'images')
            : $artwork->media()->where('collection_name', 'images')->get();

        return $images->count() === 1 && $this->matchesExistingMedia($images->first(), $file, $size, $lastModified);
    }

    /**
     * @param  array{disk: string, path: string, name: string, extension: string, size?: int, last_modified?: int}|null  $file
     * @return 'imported'|'skipped'|'missing'
     */
    public function syncArtwork(Artwork $artwork, ?array $file): string
    {
        if ($file === null) {
            return 'missing';
        }

        $storage = Storage::disk($file['disk']);
        $size = $file['size'] ?? $storage->size($file['path']);
        $lastModified = $file['last_modified'] ?? $storage->lastModified($file['path']);

        if ($artwork->relationLoaded('media')) {
            $loadedImages = $artwork->media->where('collection_name', 'images');

            if ($loadedImages->count() === 1 && $this->matchesExistingMedia($loadedImages->first(), $file, $size, $lastModified)) {
                return 'skipped';
            }
        }

        $connection = $artwork->getConnection();

        $lock = Cache::lock('artwork-media:'.$artwork->getKey(), 7500);
        $lock->block(10);

        try {
            $addedMedia = null;
            $synchronize = function () use ($artwork, $file, $storage, $size, $lastModified, $connection, $lock, &$addedMedia): string {
                $connection->afterRollBack(fn (): bool => $lock->release());
                $oldMedia = $artwork->media()->where('collection_name', 'images')->get();
                $matchingMedia = $oldMedia->first(fn (Media $media): bool => $this->matchesExistingMedia($media, $file, $size, $lastModified));

                if ($matchingMedia !== null) {
                    $supersededMedia = $oldMedia->except($matchingMedia->getKey());

                    if ($supersededMedia->isNotEmpty()) {
                        $connection->afterCommit(function () use ($supersededMedia): void {
                            foreach ($supersededMedia as $superseded) {
                                $this->deleteSupersededMedia($superseded);
                            }
                        });
                    }

                    $connection->afterCommit(fn (): bool => $lock->release());

                    return 'skipped';
                }

                try {
                    $media = $this->ingestSourceFile($artwork, $file, $storage, $size, $lastModified);
                } catch (Throwable $exception) {
                    foreach ($artwork->media()->where('collection_name', 'images')->whereNotIn('id', $oldMedia->modelKeys())->get() as $partialMedia) {
                        $this->deleteSupersededMedia($partialMedia);
                    }

                    throw $exception;
                }

                $addedMedia = $media;
                $connection->afterRollBack(function () use ($media): void {
                    $this->removeMediaFiles($media);
                });

                $connection->afterCommit(function () use ($oldMedia): void {
                    foreach ($oldMedia as $superseded) {
                        $this->deleteSupersededMedia($superseded);
                    }
                });

                $connection->afterCommit(fn (): bool => $lock->release());

                return 'imported';
            };

            $result = $connection->transaction($synchronize);

            if ($connection->transactionLevel() > 0) {
                $connection->afterRollBack(function () use ($addedMedia, $lock): void {
                    if ($addedMedia !== null) {
                        $this->removeMediaFiles($addedMedia);
                    }

                    $lock->release();
                });
            }

            return $result;
        } catch (Throwable $exception) {
            $lock->release();

            throw $exception;
        }
    }

    public function storeUploadedFile(Artwork $artwork, UploadedFile|string $file): ?Media
    {
        if ($file instanceof UploadedFile) {
            $sourcePath = $file->getRealPath();

            if ($sourcePath === false) {
                return null;
            }

            return $this->storeNormalizedMedia(
                artwork: $artwork,
                localSourcePath: $sourcePath,
                originalFileName: $file->getClientOriginalName(),
                customProperties: [
                    'original_filename' => $file->getClientOriginalName(),
                ],
                preserveSource: true,
            );
        }

        $sourcePath = Storage::disk('local')->path($file);

        if (! \is_file($sourcePath)) {
            return null;
        }

        $originalFileName = \basename($file);

        return $this->storeNormalizedMedia(
            artwork: $artwork,
            localSourcePath: $sourcePath,
            originalFileName: $originalFileName,
            customProperties: [
                'original_filename' => $originalFileName,
            ],
            preserveSource: false,
        );
    }

    /**
     * @param  array{disk: string, path: string, name: string, extension: string, size?: int, last_modified?: int}  $file
     */
    private function matchesExistingMedia(
        Media $media,
        array $file,
        int $size,
        int $lastModified,
    ): bool {
        return $media->getCustomProperty('source_disk') === $file['disk']
            && $media->getCustomProperty('source_path') === $file['path']
            && (int) $media->getCustomProperty('source_size') === $size
            && (int) $media->getCustomProperty('source_last_modified') === $lastModified;
    }

    /**
     * @param  array{disk: string, path: string, name: string, extension: string, size?: int, last_modified?: int}  $file
     */
    private function ingestSourceFile(
        Artwork $artwork,
        array $file,
        FilesystemContract $storage,
        int $size,
        int $lastModified,
    ): Media {
        $downloadedTempPath = null;

        try {
            if ($storage instanceof FilesystemAdapter && config("filesystems.disks.{$file['disk']}.driver") === 'local') {
                $localSourcePath = $storage->path($file['path']);
            } else {
                $downloadedTempPath = $this->downloadToTempFile($storage, $file['path'], $file['extension']);
                $localSourcePath = $downloadedTempPath;
            }

            return $this->storeNormalizedMedia(
                artwork: $artwork,
                localSourcePath: $localSourcePath,
                originalFileName: $file['name'],
                customProperties: [
                    'original_filename' => $file['name'],
                    'source_disk' => $file['disk'],
                    'source_path' => $file['path'],
                    'source_size' => $size,
                    'source_last_modified' => $lastModified,
                ],
                preserveSource: true,
            );
        } finally {
            if ($downloadedTempPath !== null && \is_file($downloadedTempPath)) {
                @\unlink($downloadedTempPath);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $customProperties
     */
    private function storeNormalizedMedia(
        Artwork $artwork,
        string $localSourcePath,
        string $originalFileName,
        array $customProperties,
        bool $preserveSource,
    ): Media {
        $normalized = $this->normalizer->normalize($localSourcePath, $originalFileName);

        try {
            $fileAdder = $artwork->addMedia($normalized['path']);

            if (! $normalized['temporary'] && $preserveSource) {
                $fileAdder->preservingOriginal();
            }

            $media = $fileAdder
                ->usingName(\pathinfo($originalFileName, PATHINFO_FILENAME))
                ->usingFileName($normalized['file_name'])
                ->withCustomProperties($customProperties)
                ->toMediaCollection('images');

            if ($normalized['temporary'] && ! $preserveSource && \is_file($localSourcePath)) {
                @\unlink($localSourcePath);
            }

            return $media;
        } finally {
            if ($normalized['temporary'] && \is_file($normalized['path'])) {
                @\unlink($normalized['path']);
            }
        }
    }

    private function downloadToTempFile(FilesystemContract $storage, string $path, string $extension): string
    {
        $stream = $storage->readStream($path);

        if (! \is_resource($stream)) {
            throw new RuntimeException("Unable to read source media file: {$path}");
        }

        $tmpPath = \sys_get_temp_dir().'/art-src-'.\uniqid('', true).'.'.$extension;
        $dest = \fopen($tmpPath, 'wb');

        if ($dest === false) {
            \fclose($stream);

            throw new RuntimeException("Unable to create temporary file for: {$path}");
        }

        \stream_copy_to_stream($stream, $dest);
        \fclose($stream);
        \fclose($dest);

        return $tmpPath;
    }

    private function removeMediaFiles(Media $media): void
    {
        try {
            app(Filesystem::class)->removeAllFiles($media);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function deleteSupersededMedia(Media $media): void
    {
        try {
            $media->delete();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
