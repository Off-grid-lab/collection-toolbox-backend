<?php

namespace Metafori\Art\Import\Csv;

use Metafori\Art\Exceptions\UnreadableImportSource;

class CsvStream
{
    private bool $closed = false;

    /**
     * @param  resource  $stream
     */
    public function __construct(
        private mixed $stream,
        private readonly bool $ownsStream = true,
    ) {}

    /**
     * @return list<string|null>|false
     */
    public function readRow(): array|false
    {
        if ($this->closed || ! \is_resource($this->stream)) {
            throw new UnreadableImportSource('The import source is closed.');
        }

        return \fgetcsv($this->stream, escape: '');
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        if ($this->ownsStream && \is_resource($this->stream)) {
            \fclose($this->stream);
        }

        $this->closed = true;
    }

    public function __destruct()
    {
        $this->close();
    }
}
