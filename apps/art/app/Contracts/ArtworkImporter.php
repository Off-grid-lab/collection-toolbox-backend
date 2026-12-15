<?php

namespace Metafori\Art\Contracts;

use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\ArtworkImportRun;

interface ArtworkImporter
{
    /** @return list<string> */
    public function validateHeaders(mixed $file, ?string $disk = null): array;

    public function createRun(
        string $path,
        string $originalFileName,
        ?string $disk = null,
        ?bool $deleteMissing = null,
        ?ArtworkImport $import = null,
        ?string $storageDirectory = null,
    ): ArtworkImportRun;

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function applyRun(ArtworkImportRun $run): array;

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function apply(ArtworkImport|ArtworkImportRun $record): array;
}
