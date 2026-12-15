<?php

namespace Metafori\Art\Services;

use Illuminate\Support\Facades\Process;
use Imagick;
use Throwable;

class PyramidalImageNormalizer
{
    /** @var array<string, bool> */
    private static array $commandCache = [];

    /** @var list<string> */
    private const JP2_EXTENSIONS = ['jp2', 'j2k', 'jpf', 'jpx', 'jpm'];

    /**
     * Normalize a local image file into a pyramidal format suitable for IIPImage server.
     * Existing JP2 files are kept as-is without re-encoding; other formats are converted
     * to tiled pyramidal TIFF (PTIF).
     *
     * @return array{path: string, file_name: string, temporary: bool}
     */
    public function normalize(string $sourcePath, string $originalFileName): array
    {
        $extension = \mb_strtolower(\pathinfo($originalFileName, PATHINFO_EXTENSION));

        if (\in_array($extension, self::JP2_EXTENSIONS, true) || ! config('art.pyramidal_conversion', true)) {
            return [
                'path' => $sourcePath,
                'file_name' => $originalFileName,
                'temporary' => false,
            ];
        }

        $stem = \pathinfo($originalFileName, PATHINFO_FILENAME) ?: 'image';
        $targetFileName = $stem.'.tif';
        $tmpOutput = \sys_get_temp_dir().'/art-ptif-'.\uniqid('', true).'.tif';

        if ($this->convertToPyramidalTiff($sourcePath, $tmpOutput)) {
            return [
                'path' => $tmpOutput,
                'file_name' => $targetFileName,
                'temporary' => true,
            ];
        }

        if (\is_file($tmpOutput)) {
            @\unlink($tmpOutput);
        }

        return [
            'path' => $sourcePath,
            'file_name' => $originalFileName,
            'temporary' => false,
        ];
    }

    private function convertToPyramidalTiff(string $sourcePath, string $targetPath): bool
    {
        $magickCmd = $this->hasCommand('magick') ? 'magick' : ($this->hasCommand('convert') ? 'convert' : null);

        if ($magickCmd !== null) {
            $process = Process::run([
                $magickCmd,
                "{$sourcePath}[0]",
                '-auto-orient',
                '-define',
                'tiff:tile-geometry=256x256',
                '-compress',
                'jpeg',
                '-quality',
                '90',
                "ptif:{$targetPath}",
            ]);

            if ($process->successful() && \is_file($targetPath) && \filesize($targetPath) > 0) {
                return true;
            }
        }

        if (\extension_loaded('imagick')) {
            try {
                $imagick = new Imagick;
                $imagick->readImage("{$sourcePath}[0]");
                $imagick->autoOrient();
                $imagick->setOption('tiff:tile-geometry', '256x256');
                $imagick->setImageCompression(Imagick::COMPRESSION_JPEG);
                $imagick->setImageCompressionQuality(90);
                $imagick->writeImage("ptif:{$targetPath}");
                $imagick->clear();
                $imagick->destroy();

                return \is_file($targetPath) && \filesize($targetPath) > 0;
            } catch (Throwable) {
                return false;
            }
        }

        return false;
    }

    private function hasCommand(string $command): bool
    {
        return self::$commandCache[$command] ??= (function () use ($command): bool {
            $check = Process::run(['which', $command]);

            return $check->successful() && \trim($check->output()) !== '';
        })();
    }
}
