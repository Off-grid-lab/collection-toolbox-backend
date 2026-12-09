<?php

namespace Metafori\Art\Import\Csv;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Metafori\Art\Exceptions\UnreadableImportSource;

class CsvReader
{
    public function open(mixed $source, ?string $disk = null): CsvStream
    {
        $disk ??= config()->string('filesystems.default', 'local');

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

        if (\is_string($source) && Storage::disk($disk)->exists($source)) {
            $stream = Storage::disk($disk)->readStream($source);

            if (\is_resource($stream)) {
                return new CsvStream($stream);
            }
        }

        throw new UnreadableImportSource('Unable to open the import source.');
    }
}
