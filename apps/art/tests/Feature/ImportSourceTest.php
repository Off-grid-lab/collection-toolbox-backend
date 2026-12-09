<?php

namespace Metafori\Art\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Metafori\Art\Import\Csv\CsvReader;

test('the import module reads stored csv sources', function () {
    Storage::fake('local');
    Storage::disk('local')->put('imports/example.csv', "identifier,title\nA-1,Example\n");

    $csv = app(CsvReader::class)->open('imports/example.csv');

    expect($csv->readRow())->toBe(['identifier', 'title'])
        ->and($csv->readRow())->toBe(['A-1', 'Example']);

    $csv->close();
});

test('the import module does not close streams owned by callers', function () {
    $stream = \fopen('php://temp', 'r+');
    \fwrite($stream, "identifier\nA-1\n");
    \rewind($stream);

    $csv = app(CsvReader::class)->open($stream);

    expect($csv->readRow())->toBe(['identifier']);

    $csv->close();

    expect(\is_resource($stream))->toBeTrue();

    \fclose($stream);
});
