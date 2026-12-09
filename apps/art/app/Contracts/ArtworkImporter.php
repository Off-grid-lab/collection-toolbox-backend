<?php

namespace Metafori\Art\Contracts;

use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\ArtworkImportRun;

interface ArtworkImporter
{
    /** @return list<string> */
    public function validateHeaders(mixed $file, string $disk = 'local'): array;

    public function createRun(
        string $path,
        string $originalFileName,
        string $disk = 'local',
        ?bool $deleteMissing = null,
        ?ArtworkImport $import = null,
    ): ArtworkImportRun;

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function applyRun(ArtworkImportRun $run): array;

    /** @return array{rows: int, created: int, updated: int, deleted: int, failed: int} */
    public function apply(ArtworkImport|ArtworkImportRun $record): array;
}
