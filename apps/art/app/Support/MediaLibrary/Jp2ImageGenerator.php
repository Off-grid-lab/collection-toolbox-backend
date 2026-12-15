<?php

namespace Metafori\Art\Support\MediaLibrary;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Imagick;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\Conversions\ImageGenerators\ImageGenerator;
use Throwable;

class Jp2ImageGenerator extends ImageGenerator
{
    /** @var array<string, bool> */
    private static array $commandCache = [];

    public function convert(string $file, ?Conversion $conversion = null): ?string
    {
        $directory = pathinfo($file, PATHINFO_DIRNAME);
        $filename = pathinfo($file, PATHINFO_FILENAME);
        $imageFile = "{$directory}/{$filename}_preview.png";

        if (file_exists($imageFile) && filesize($imageFile) > 0) {
            return $imageFile;
        }

        // 1. Try OpenJPEG CLI (opj_decompress) for JP2 files
        $extension = \mb_strtolower(\pathinfo($file, PATHINFO_EXTENSION));
        if (\in_array($extension, ['jp2', 'j2k', 'jpf', 'jpx', 'jpm', 'mj2'], true) && $this->hasCommand('opj_decompress')) {
            $process = Process::run(['opj_decompress', '-i', $file, '-o', $imageFile]);
            if ($process->successful() && \is_file($imageFile) && \filesize($imageFile) > 0) {
                return $imageFile;
            }
        }

        // 2. Try ImageMagick CLI (magick / convert)
        $magickCmd = $this->hasCommand('magick') ? 'magick' : ($this->hasCommand('convert') ? 'convert' : null);
        if ($magickCmd !== null) {
            $process = Process::run([$magickCmd, "{$file}[0]", $imageFile]);
            if ($process->successful() && file_exists($imageFile) && filesize($imageFile) > 0) {
                return $imageFile;
            }
        }

        // 3. Fallback to Imagick PHP extension
        if (extension_loaded('imagick')) {
            try {
                $imagick = new Imagick;
                $imagick->readImage("{$file}[0]");
                $imagick->setImageFormat('png');
                $imagick->writeImage($imageFile);
                $imagick->clear();
                $imagick->destroy();

                if (file_exists($imageFile) && filesize($imageFile) > 0) {
                    return $imageFile;
                }
            } catch (Throwable) {
                // Ignore and fall through to null
            }
        }

        return null;
    }

    private static ?bool $requirementsCache = null;

    public function requirementsAreInstalled(): bool
    {
        if (self::$requirementsCache !== null) {
            return self::$requirementsCache;
        }

        // 1. Check OpenJPEG CLI (opj_decompress)
        if ($this->hasCommand('opj_decompress')) {
            return self::$requirementsCache = true;
        }

        // 2. Check Imagick PHP extension
        if (extension_loaded('imagick')) {
            try {
                if (Imagick::queryFormats('JP2*') !== [] || Imagick::queryFormats('TIFF*') !== []) {
                    return self::$requirementsCache = true;
                }
            } catch (Throwable) {
                // Ignore and fall through to CLI check
            }
        }

        // 2. Check ImageMagick CLI (magick / convert) with JP2 or TIFF format support
        $magickCmd = $this->hasCommand('magick') ? 'magick' : ($this->hasCommand('convert') ? 'convert' : null);
        if ($magickCmd !== null) {
            $process = Process::run([$magickCmd, '-list', 'format']);
            if ($process->successful() && preg_match('/\b(JP2|TIFF)\*?\b/i', $process->output())) {
                return self::$requirementsCache = true;
            }
        }

        return self::$requirementsCache = false;
    }

    public function supportedExtensions(): Collection
    {
        return collect(['jp2', 'j2k', 'jpf', 'jpx', 'jpm', 'mj2', 'tif', 'tiff']);
    }

    public function supportedMimeTypes(): Collection
    {
        return collect([
            'image/jp2',
            'image/jpx',
            'image/jpm',
            'image/jpeg2000',
            'image/jpeg2000-image',
            'image/x-jpeg2000-image',
            'image/tiff',
        ]);
    }

    protected function hasCommand(string $command): bool
    {
        return self::$commandCache[$command] ??= (function () use ($command): bool {
            $check = Process::run(['which', $command]);

            return $check->successful() && trim($check->output()) !== '';
        })();
    }
}
