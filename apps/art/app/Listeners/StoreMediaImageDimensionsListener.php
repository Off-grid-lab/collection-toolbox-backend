<?php

namespace Metafori\Art\Listeners;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;
use Spatie\MediaLibrary\Conversions\Events\ConversionWillStartEvent;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
use WeakMap;

class StoreMediaImageDimensionsListener
{
    /** @var WeakMap<Media, string>|null */
    private static ?WeakMap $conversionTempDirs = null;

    public function handle(ConversionWillStartEvent|ConversionHasBeenCompletedEvent $event): void
    {
        if ($event instanceof ConversionWillStartEvent) {
            self::tempDirs()[$event->media] = \pathinfo($event->copiedOriginalFile, PATHINFO_DIRNAME);

            return;
        }

        $media = $event->media;
        $conversionName = $event->conversion->getName();
        $tempDirs = self::tempDirs();
        $tempDir = $tempDirs[$media] ?? null;
        unset($tempDirs[$media]);

        $dimensions = null;

        if ($tempDir !== null) {
            $localConversionFile = $tempDir.'/'.$event->conversion->getConversionFile($media);

            if (\is_file($localConversionFile)) {
                $dimensions = $this->extractDimensionsFromFile($localConversionFile);
            }
        }

        $dimensions ??= $this->resolveConversionDimensions($media, $conversionName);

        if ($dimensions === null) {
            return;
        }

        $media->setCustomProperty("conversions.{$conversionName}", $dimensions);
        $media->saveQuietly();
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function resolveConversionDimensions(Media $media, string $conversionName): ?array
    {
        $diskName = $media->conversions_disk ?: $media->disk;

        if (config("filesystems.disks.{$diskName}.driver") === 'local') {
            $path = $media->getPath($conversionName);

            return \is_file($path) ? $this->extractDimensionsFromFile($path) : null;
        }

        $relativePath = $media->getPathRelativeToRoot($conversionName);
        $tmpPath = null;

        try {
            $stream = Storage::disk($diskName)->readStream($relativePath);

            if (! \is_resource($stream)) {
                return null;
            }

            $tmpPath = \tempnam(\sys_get_temp_dir(), 'art-dim-');

            if ($tmpPath === false) {
                \fclose($stream);

                return null;
            }

            $dest = \fopen($tmpPath, 'wb');

            if ($dest === false) {
                \fclose($stream);

                return null;
            }

            \stream_copy_to_stream($stream, $dest);
            \fclose($stream);
            \fclose($dest);

            return $this->extractDimensionsFromFile($tmpPath);
        } catch (Throwable) {
            return null;
        } finally {
            if (\is_string($tmpPath) && \is_file($tmpPath)) {
                @\unlink($tmpPath);
            }
        }
    }

    /**
     * @return WeakMap<Media, string>
     */
    private static function tempDirs(): WeakMap
    {
        return self::$conversionTempDirs ??= new WeakMap;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function extractDimensionsFromFile(string $path): ?array
    {
        $info = @\getimagesize($path);

        if ($info === false) {
            return null;
        }

        $width = (int) $info[0];
        $height = (int) $info[1];

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
        ];
    }
}
