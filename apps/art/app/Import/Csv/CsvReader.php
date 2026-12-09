<?php

namespace Metafori\Art\Import\Csv;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Metafori\Art\Exceptions\UnreadableImportSource;

class CsvReader
{
    public function open(mixed $source, string $disk = 'local'): CsvStream
    {
        if (\is_array($source)) {
            $source = \count($source) > 0 ? \reset($source) : null;
        }

        if (\is_resource($source)) {
            return new CsvStream($source, ownsStream: false);
        }

        if ($source instanceof UploadedFile) {
            $stream = $source instanceof TemporaryUploadedFile
                ? $source->readStream()
                : \fopen($source->getRealPath(), 'r');

            if (\is_resource($stream)) {
                return new CsvStream($stream);
            }
        }

        if (\is_string($source)) {
            $stream = $this->openPath($source, $disk);

            if (\is_resource($stream)) {
                return new CsvStream($stream);
            }
        }

        throw new UnreadableImportSource('Unable to open the import source.');
    }

    /**
     * @return resource|false
     */
    private function openPath(string $path, string $disk): mixed
    {
        if (! Storage::disk($disk)->exists($path)) {
            $temporaryDisk = config('livewire.temporary_file_upload.disk', 'local');

            if (Storage::disk($temporaryDisk)->exists($path)) {
                $disk = $temporaryDisk;
            }
        }

        if (Storage::disk($disk)->exists($path)) {
            return Storage::disk($disk)->readStream($path);
        }

        return \is_file($path) ? \fopen($path, 'r') : false;
    }
}
