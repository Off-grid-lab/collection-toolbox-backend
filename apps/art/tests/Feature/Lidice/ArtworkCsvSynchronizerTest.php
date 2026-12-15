<?php

namespace Metafori\Art\Tests\Feature\Lidice;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Exceptions\UnreadableImportSource;
use Metafori\Art\Jobs\ProcessArtworkImportRunJob;
use Metafori\Art\Lidice\Jobs\ImportArtworkMediaJob;
use Metafori\Art\Lidice\Jobs\SyncArtworkMediaJob;
use Metafori\Art\Lidice\Services\ArtworkCsvSynchronizer;
use Metafori\Art\Lidice\Services\ArtworkMediaSynchronizer;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Models\Collection;
use Metafori\Art\Services\ArtworkMediaWriter;
use Metafori\Art\Support\TranslatableMessage;
use Metafori\Core\Enums\DatePrecision;
use Metafori\Core\Models\Person;
use Mockery\Expectation;
use RuntimeException;

use function Pest\Laravel\mock;
use function Pest\Laravel\partialMock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

test('validates headers without row data pre-checks and applies mapped rows on the fly', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'F-001',
            'autor' => 'ČTK (fotograf); autor neznámý',
            'název' => 'Lidice',
            'datace' => '1947',
            'rozměry' => 'v=13cm; š=18cm',
            'druh' => 'pozitiv',
            'materiál' => 'papír polokarton',
            'technika' => 'černobílá fotografie',
            'sbírka ' => 'Fotografie, filmy, videozáznamy a jiná média',
            'od' => '1947',
            'do' => '1947',
        ]),
    ]);
    $synchronizer = app(ArtworkCsvSynchronizer::class);

    expect(Artwork::query()->count())->toBe(0);

    $result = $synchronizer->apply($import);
    $artwork = Artwork::query()->where('identifier', 'F-001')->firstOrFail();

    expect($result)->toMatchArray(['created' => 1, 'updated' => 0, 'deleted' => 0, 'failed' => 0])
        ->and($artwork->getTranslation('title', 'cs'))->toBe('Lidice')
        ->and($artwork->creation_date_start?->toDateString())->toBe('1947-01-01')
        ->and($artwork->creation_date_end?->toDateString())->toBe('1947-12-31')
        ->and($artwork->creation_date?->isRange)->toBeFalse()
        ->and($artwork->object_types->all())->toBe([ObjectType::Positive])
        ->and($artwork->mediums->all())->toBe([Medium::PaperCardboard])
        ->and($artwork->techniques->all())->toBe([Technique::BlackAndWhitePhotography])
        ->and($artwork->measurements->first()->type)->toBe(MeasurementType::Height)
        ->and($artwork->measurements->first()->value)->toBe(13.0)
        ->and($artwork->measurements->first()->unit)->toBe(MeasurementUnit::Cm)
        ->and($artwork->authors()->pluck('label')->all())->toBe(['ČTK (fotograf)', 'autor neznámý'])
        ->and($artwork->collections()->firstOrFail()->getTranslation('title', 'cs'))->toBe('Fotografie, filmy, videozáznamy a jiná média')
        ->and($artwork->artwork_import_id)->toBe($import->id)
        ->and($artwork->slug)->toBe('CZE:LM.F-001')
        ->and($import->artworks()->pluck('artworks.id')->all())->toBe([$artwork->id])
        ->and($import->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::Completed)
        ->and($import->latestRun->fresh()->result)->toMatchArray([
            'rows' => 1,
            'created' => 1,
            'updated' => 0,
            'deleted' => 0,
            'failed' => 0,
        ]);
});

test('uses the synchronizer locale independently of the application locale without storing it on runs', function (): void {
    app()->setLocale('en');

    $path = 'artwork-imports/runs/fixed-locale.csv';
    Storage::disk('local')->put($path, artworkCsv([
        artworkCsvRow(['název' => 'Český název', 'datace' => '1947']),
    ]));

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $run = $synchronizer->createRun($path, 'fixed-locale.csv');

    app()->setLocale('sk');
    $result = $synchronizer->applyRun($run);
    $artwork = Artwork::query()->where('identifier', 'F-001')->firstOrFail();

    expect($result['failed'])->toBe(0)
        ->and($artwork->getTranslations('title'))->toBe(['cs' => 'Český název'])
        ->and($artwork->getTranslations('dating'))->toBe(['cs' => '1947'])
        ->and($artwork->collections()->firstOrFail()->getTranslations('title'))->toBe(['cs' => 'Photography'])
        ->and($run->fresh()->getAttributes())->not->toHaveKey('locale')
        ->and(Schema::hasColumn('artwork_import_runs', 'locale'))->toBeFalse();
});

test('fails to create a run if required csv headers are missing', function () {
    $badCsv = "inventární číslo,autor,název\nF-001,autor,Název\n";
    $path = 'artwork-imports/runs/bad_headers.csv';
    Storage::disk('local')->put($path, $badCsv);

    $synchronizer = app(ArtworkCsvSynchronizer::class);

    expect(fn () => $synchronizer->createRun($path, 'bad_headers.csv'))
        ->toThrow(InvalidArgumentException::class, __('art::ui.validation.missing_csv_columns', ['columns' => 'datace']));
});

test('maps photograph work type and color photography technique', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'PHOTO-01',
            'druh' => 'fotografie',
            'technika' => 'barevná fotografie',
        ]),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $result = $synchronizer->apply($import);
    $artwork = Artwork::query()->where('identifier', 'PHOTO-01')->firstOrFail();

    expect($result['created'])->toBe(1)
        ->and($artwork->work_types->all())->toBe([WorkType::Photograph])
        ->and($artwork->object_types->all())->toBe([])
        ->and($artwork->techniques->all())->toBe([Technique::ColorPhotography]);
});

test('imports production dates with year precision and sets range false when earliest equals latest', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'RANGE-1',
            'od' => '1920',
            'do' => '1935',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'SAME-1',
            'od' => '1947',
            'do' => '1947',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'SINGLE-OD',
            'od' => '1950',
            'do' => '',
        ]),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $synchronizer->apply($import);

    $ranged = Artwork::query()->where('identifier', 'RANGE-1')->firstOrFail();
    $same = Artwork::query()->where('identifier', 'SAME-1')->firstOrFail();
    $single = Artwork::query()->where('identifier', 'SINGLE-OD')->firstOrFail();

    expect($ranged->creation_date_start?->toDateString())->toBe('1920-01-01')
        ->and($ranged->creation_date_end?->toDateString())->toBe('1935-12-31')
        ->and($ranged->creation_date?->isRange)->toBeTrue()
        ->and($ranged->creation_date?->startPrecision)->toBe(DatePrecision::Year)
        ->and($ranged->creation_date?->endPrecision)->toBe(DatePrecision::Year)
        ->and($ranged->creation_date_settings)->toBe([
            'is_range' => true,
            'start_precision' => 'year',
            'end_precision' => 'year',
        ])
        ->and($same->creation_date_start?->toDateString())->toBe('1947-01-01')
        ->and($same->creation_date_end?->toDateString())->toBe('1947-12-31')
        ->and($same->creation_date?->isRange)->toBeFalse()
        ->and($same->creation_date?->startPrecision)->toBe(DatePrecision::Year)
        ->and($same->creation_date_settings)->toBe([
            'is_range' => false,
            'precision' => 'year',
        ])
        ->and($single->creation_date_start?->toDateString())->toBe('1950-01-01')
        ->and($single->creation_date_end?->toDateString())->toBe('1950-12-31')
        ->and($single->creation_date?->isRange)->toBeFalse()
        ->and($single->creation_date?->startPrecision)->toBe(DatePrecision::Year)
        ->and($single->creation_date_settings)->toBe([
            'is_range' => false,
            'precision' => 'year',
        ]);
});

test('updates an artwork by its generated slug without creating a duplicate', function () {
    $artwork = Artwork::factory()->csvImport()->create([
        'identifier' => 'F-001',
        'title' => ['cs' => 'Old title', 'en' => 'English title'],
    ]);
    $artwork->authors()->create(['label' => 'Old author']);
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'F-001',
            'autor' => 'New author',
            'název' => 'New title',
        ]),
    ]);
    $synchronizer = app(ArtworkCsvSynchronizer::class);

    $result = $synchronizer->apply($import);
    $artwork->refresh();

    expect($result)->toMatchArray(['created' => 0, 'updated' => 1, 'deleted' => 0, 'failed' => 0])
        ->and(Artwork::query()->where('identifier', 'F-001')->count())->toBe(1)
        ->and($artwork->getTranslation('title', 'cs'))->toBe('New title')
        ->and($artwork->getTranslation('title', 'en'))->toBe('English title')
        ->and($artwork->authors()->pluck('label')->all())->toBe(['New author']);
});

test('differentially syncs authors preserving mapped person and author record', function () {
    $person = Person::factory()->create();
    $artwork = Artwork::factory()->csvImport()->create([
        'identifier' => 'F-001',
    ]);
    $existingKeptAuthor = $artwork->authors()->create([
        'label' => 'Kept Author',
        'person_id' => $person->id,
        'sort_order' => 0,
    ]);
    $existingRemovedAuthor = $artwork->authors()->create([
        'label' => 'Removed Author',
        'person_id' => null,
        'sort_order' => 1,
    ]);

    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'F-001',
            'autor' => 'Added Author ; Kept Author',
        ]),
    ]);
    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $synchronizer->apply($import);

    $artwork->refresh();
    $authors = $artwork->authors()->orderBy('sort_order')->get();

    expect($authors)->toHaveCount(2)
        ->and($authors[0]->label)->toBe('Added Author')
        ->and($authors[0]->sort_order)->toBe(0)
        ->and($authors[0]->person_id)->toBeNull()
        ->and($authors[1]->id)->toBe($existingKeptAuthor->id)
        ->and($authors[1]->label)->toBe('Kept Author')
        ->and($authors[1]->sort_order)->toBe(1)
        ->and($authors[1]->person_id)->toBe($person->id);

    expect(ArtworkAuthor::find($existingRemovedAuthor->id))->toBeNull();
});

test('deletes only missing artworks owned by the import when enabled', function () {
    $kept = Artwork::factory()->csvImport()->create(['identifier' => 'F-001']);
    $deleted = Artwork::factory()->csvImport()->create(['identifier' => 'F-OLD']);
    $otherArtwork = Artwork::factory()->csvImport()->create(['identifier' => 'OTHER']);
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-001', 'název' => 'Kept']),
    ], deleteMissing: true);
    $import->artworks()->saveMany([$kept, $deleted]);
    $synchronizer = app(ArtworkCsvSynchronizer::class);

    $result = $synchronizer->apply($import);

    expect($result['deleted'])->toBe(1)
        ->and(Artwork::query()->find($kept->id))->not->toBeNull()
        ->and(Artwork::query()->find($deleted->id))->toBeNull()
        ->and(Artwork::query()->find($otherArtwork->id))->not->toBeNull();
});

test('does not delete artworks when deletion is disabled', function () {
    $old = Artwork::factory()->csvImport()->create(['identifier' => 'F-OLD']);
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-001']),
    ]);
    $import->artworks()->save($old);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result['deleted'])->toBe(0)
        ->and(Artwork::query()->find($old->id))->not->toBeNull()
        ->and($import->latestRun->fresh()->result['deleted'])->toBe(0);
});

test('blocks an invalid empty identifier file without deleting records', function () {
    $old = Artwork::factory()->csvImport()->create(['identifier' => 'F-OLD']);
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => '']),
    ], deleteMissing: true);
    $import->artworks()->save($old);
    $synchronizer = app(ArtworkCsvSynchronizer::class);

    $result = $synchronizer->apply($import);

    expect($result['failed'])->toBe(1)
        ->and($result['created'])->toBe(0)
        ->and(Artwork::find($old->id))->not->toBeNull()
        ->and($import->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::Failed);
});

test('if some records fail to import the run continues with the next record', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'VALID-01',
            'název' => 'Valid Artwork 1',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'INVALID-ROW',
            'od' => 'invalid-year',
            'název' => 'Broken Row',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'VALID-02',
            'název' => 'Valid Artwork 2',
        ]),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $result = $synchronizer->apply($import);

    expect($result['created'])->toBe(2)
        ->and($result['failed'])->toBe(1)
        ->and(Artwork::where('identifier', 'VALID-01')->exists())->toBeTrue()
        ->and(Artwork::where('identifier', 'VALID-02')->exists())->toBeTrue()
        ->and(Artwork::where('identifier', 'INVALID-ROW')->exists())->toBeFalse()
        ->and($import->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::CompletedWithErrors);
});

test('imports 1100 rows and deletes missing artworks across deletion chunks', function () {
    Artwork::factory()->csvImport()->create(['identifier' => 'F-BATCH-1']);
    Artwork::factory()->csvImport()->create(['identifier' => 'F-BATCH-2']);
    $old = Artwork::factory()->csvImport()->create(['identifier' => 'F-OLD-DELETION']);

    $rows = [];
    for ($i = 1; $i <= 1100; $i++) {
        $rows[] = artworkCsvRow([
            'inventární číslo' => "F-BATCH-{$i}",
            'název' => "Artwork {$i}",
        ]);
    }

    $import = createArtworkImport($rows, deleteMissing: true);
    $import->artworks()->save($old);
    $synchronizer = app(ArtworkCsvSynchronizer::class);

    $result = $synchronizer->apply($import);

    expect($result)->toMatchArray(['created' => 1098, 'updated' => 2, 'deleted' => 1, 'failed' => 0])
        ->and(Artwork::query()->count())->toBe(1100)
        ->and(Artwork::query()->where('identifier', 'F-OLD-DELETION')->exists())->toBeFalse()
        ->and($import->latestRun->fresh()->result)->toMatchArray([
            'rows' => 1100,
            'created' => 1098,
            'updated' => 2,
            'deleted' => 1,
            'failed' => 0,
        ]);
});

test('one item cannot belong to multiple imports and is flagged as an error on the fly', function () {
    $import1 = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'MULTI-01',
            'název' => 'Initial Import',
        ]),
    ], fileName: 'import_first.csv');

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $synchronizer->apply($import1);

    $artwork = Artwork::query()->where('identifier', 'MULTI-01')->firstOrFail();
    expect($artwork->artwork_import_id)->toBe($import1->id);

    $import2 = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'MULTI-01',
            'název' => 'Second Import',
        ]),
    ], fileName: 'import_second.csv');

    $result2 = $synchronizer->apply($import2);

    expect($result2['failed'])->toBe(1)
        ->and($import2->latestRun->fresh()->errors[0]['row'])->toBe(2)
        ->and($import2->latestRun->fresh()->errors[0]['identifier'])->toBe('MULTI-01')
        ->and($import2->latestRun->fresh()->errors[0]['artwork_id'])->toBe($artwork->id)
        ->and($import2->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::Failed)
        ->and($import2->latestRun->fresh()->error)->toContain(__('art::ui.validation.identifier_already_belongs_to_other_import', [
            'identifier' => 'MULTI-01',
            'import' => 'import_first.csv',
        ]));
});

test('if import with the same filename already exists, it updates the previous import', function () {
    $import1 = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'SAME-01',
            'název' => 'Version 1',
        ]),
    ], fileName: 'same_file.csv');

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $synchronizer->apply($import1);

    expect(ArtworkImport::where('file_name', 'same_file.csv')->count())->toBe(1)
        ->and($import1->runs()->count())->toBe(1);

    // Upload new CSV with identical filename
    $v2Path = 'artwork-imports/runs/same_file_v2.csv';
    Storage::disk('local')->put($v2Path, artworkCsv([
        artworkCsvRow([
            'inventární číslo' => 'SAME-01',
            'název' => 'Version 2',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'SAME-02',
            'název' => 'New in Version 2',
        ]),
    ]));

    $run2 = $synchronizer->createRun($v2Path, 'same_file.csv');

    expect($run2->artwork_import_id)->toBe($import1->id)
        ->and($import1->fresh()->runs()->count())->toBe(2);

    $synchronizer->applyRun($run2);

    $artwork1 = Artwork::where('identifier', 'SAME-01')->firstOrFail();
    $artwork2 = Artwork::where('identifier', 'SAME-02')->firstOrFail();

    expect($artwork1->getTranslation('title', 'cs'))->toBe('Version 2')
        ->and($artwork2->getTranslation('title', 'cs'))->toBe('New in Version 2')
        ->and($artwork1->artwork_import_id)->toBe($import1->id)
        ->and($artwork2->artwork_import_id)->toBe($import1->id);
});

test('captures row number, identifier, and possible artwork id on errors', function () {
    $existing = Artwork::factory()->csvImport()->create([
        'identifier' => 'EXISTING-01',
    ]);

    $import = createArtworkImport([
        // Row 2: existing artwork, but invalid year
        artworkCsvRow([
            'inventární číslo' => 'EXISTING-01',
            'rok akvizice' => 'not-a-year',
        ]),
        // Row 3: non-existing artwork, unknown medium
        artworkCsvRow([
            'inventární číslo' => 'NEW-UNKNOWN',
            'materiál' => 'unknown-material-xyz',
        ]),
        // Row 4: missing identifier
        artworkCsvRow([
            'inventární číslo' => '',
        ]),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $result = $synchronizer->apply($import);

    $errors = $import->latestRun->fresh()->errors;

    expect($result['failed'])->toBe(3)
        ->and($result)->not->toHaveKey('errors')
        ->and($import->latestRun->fresh()->result)->not->toHaveKey('errors')
        ->and($errors)->toHaveCount(3);

    // Row 2: existing artwork with invalid year
    expect($errors[0]['row'])->toBe(2)
        ->and($errors[0]['identifier'])->toBe('EXISTING-01')
        ->and($errors[0]['artwork_id'])->toBe($existing->id)
        ->and(TranslatableMessage::translate($errors[0]['message']))->toContain('not-a-year');

    // Row 3: non-existing artwork with invalid medium
    expect($errors[1]['row'])->toBe(3)
        ->and($errors[1]['identifier'])->toBe('NEW-UNKNOWN')
        ->and($errors[1]['artwork_id'])->toBeNull()
        ->and(TranslatableMessage::translate($errors[1]['message']))->toContain('unknown-material-xyz');

    // Row 4: missing identifier
    expect($errors[2]['row'])->toBe(4)
        ->and($errors[2]['identifier'])->toBeNull()
        ->and($errors[2]['artwork_id'])->toBeNull()
        ->and(TranslatableMessage::translate($errors[2]['message']))->toBe(__('art::ui.validation.inventory_number_required'));

    $run = $import->latestRun->fresh();
    expect($run->errors)->toHaveCount(3)
        ->and($run->errors[0]->row)->toBe(2)
        ->and($run->errors[0]->identifier)->toBe('EXISTING-01')
        ->and($run->errors[0]->artwork_id)->toBe($existing->id)
        ->and($run->errors[0]->message)->toContain('not-a-year')
        ->and($run->errors[1]->row)->toBe(3)
        ->and($run->errors[1]->identifier)->toBe('NEW-UNKNOWN')
        ->and($run->errors[1]->artwork_id)->toBeNull()
        ->and($run->errors[2]->row)->toBe(4)
        ->and($run->errors[2]->identifier)->toBeNull()
        ->and($run->errors[2]->artwork_id)->toBeNull();

    // Verify errors are not stored translated in the database
    expect($run->getRawOriginal('error'))->not->toBe($run->error)
        ->and($run->errors[2]->getRawOriginal('message'))->not->toBe($run->errors[2]->message);

    // Verify dynamic translations across locales
    app()->setLocale('cs');
    expect($run->errors[2]->message)->toBe('Inventární číslo je povinné.')
        ->and($run->error)->toContain('Neplatný rok');

    app()->setLocale('en');
    expect($run->errors[2]->message)->toBe('Inventory number is required.')
        ->and($run->error)->toContain('Invalid year');

    app()->setLocale('sk');
    expect($run->errors[2]->message)->toBe('Inventárne číslo je povinné.')
        ->and($run->error)->toContain('Neplatný rok');
});

test('updates an existing artwork with the same slug even when its inventory number differs', function () {
    $artwork = Artwork::factory()->csvImport()->create(['identifier' => 'OLD-IDENTIFIER', 'slug' => 'CZE:LM.DUP-01']);

    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'DUP-01',
        ]),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $result = $synchronizer->apply($import);

    expect($result)->toMatchArray(['failed' => 0, 'created' => 0, 'updated' => 1])
        ->and($artwork->fresh()->identifier)->toBe('DUP-01')
        ->and(Artwork::query()->count())->toBe(1);
});

test('does not overwrite a different slug sharing the same inventory number', function (): void {
    $other = Artwork::factory()->create([
        'identifier' => 'F-001',
        'slug' => 'ANOTHER:F-001',
        'title' => ['cs' => 'Other artwork'],
    ]);
    $import = createArtworkImport([artworkCsvRow(['název' => 'Imported artwork'])]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result)->toMatchArray(['created' => 1, 'updated' => 0, 'failed' => 0])
        ->and($other->fresh()->getTranslation('title', 'cs'))->toBe('Other artwork')
        ->and($other->fresh()->artwork_import_id)->toBeNull()
        ->and(Artwork::query()->where('slug', 'CZE:LM.F-001')->firstOrFail()->getTranslation('title', 'cs'))->toBe('Imported artwork');
});

test('clears empty Czech title and dating while preserving other translations', function (): void {
    $artwork = Artwork::factory()->csvImport()->create([
        'identifier' => 'F-001',
        'title' => ['cs' => 'Old title', 'en' => 'English title'],
        'dating' => ['cs' => 'Stará datace', 'en' => 'English dating'],
    ]);
    $import = createArtworkImport([artworkCsvRow(['název' => '', 'datace' => ''])]);

    app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($artwork->fresh()->getTranslations('title'))->toBe(['en' => 'English title'])
        ->and($artwork->fresh()->getTranslations('dating'))->toBe(['en' => 'English dating']);
});

test('rejects duplicate slugs produced by different inventory numbers in the same CSV', function (): void {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F/001']),
        artworkCsvRow(['inventární číslo' => 'F-001']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result)->toMatchArray(['created' => 1, 'failed' => 1])
        ->and(Artwork::query()->count())->toBe(1)
        ->and($import->latestRun->fresh()->errors->first()->row)->toBe(3);
});

test('CSV import does not scan media synchronously and ProcessArtworkImportRunJob dispatches ImportArtworkMediaJob', function (): void {
    Queue::fake();
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-001']),
        artworkCsvRow(['inventární číslo' => 'F-002']),
    ]);
    $import->update(['storage_directory' => 'lidice']);
    $run = $import->latestRun;
    $run->update(['storage_directory' => 'lidice']);

    $media = partialMock(ArtworkMediaSynchronizer::class);
    $expectation = $media->shouldReceive('buildFileIndex');
    if ($expectation instanceof Expectation) {
        $expectation->never();
    }

    (new ProcessArtworkImportRunJob($run))->handle(app(ArtworkCsvSynchronizer::class));

    expect($run->fresh()->status)->toBe(ArtworkImportRunStatus::Completed)
        ->and(Artwork::query()->count())->toBe(2);

    Queue::assertPushed(ImportArtworkMediaJob::class, function (ImportArtworkMediaJob $job) use ($import): bool {
        return $job->importId === $import->id && $job->directory === 'lidice';
    });
});

test('ProcessArtworkImportRunJob does not dispatch ImportArtworkMediaJob when no rows succeed', function (): void {
    Queue::fake();
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => '']),
    ]);
    $run = $import->latestRun;

    (new ProcessArtworkImportRunJob($run))->handle(app(ArtworkCsvSynchronizer::class));

    expect($run->fresh()->status)->toBe(ArtworkImportRunStatus::Failed);
    Queue::assertNotPushed(ImportArtworkMediaJob::class);
});

test('CSV import dispatches async media sync that selects one child image and uses the media-library conversion disk', function (): void {
    Queue::fake();
    Storage::fake('media-inbox');
    Storage::fake('public');
    config()->set('filesystems.disks.conversions', ['driver' => 'local']);
    Storage::fake('conversions');
    config()->set('art.media_inbox_disk', 'media-inbox');
    config()->set('media-library.disk_name', 'public');
    config()->set('media-library.conversions_disk_name', 'conversions');
    $image = UploadedFile::fake()->image('image.jpg');
    Storage::disk('media-inbox')->put('JI0046-1.jpg', \file_get_contents($image->getRealPath()));
    Storage::disk('media-inbox')->put('JI0046_1.png', \file_get_contents($image->getRealPath()));
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'JI0046']),
        artworkCsvRow(['inventární číslo' => 'JI0046/1']),
    ]);

    (new ProcessArtworkImportRunJob($import->latestRun))->handle(app(ArtworkCsvSynchronizer::class));

    expect($import->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::Completed);
    $parent = Artwork::query()->where('slug', 'CZE:LM.JI0046')->firstOrFail();
    $child = Artwork::query()->where('slug', 'CZE:LM.JI0046-1')->firstOrFail();
    expect($parent->media()->count())->toBe(0)
        ->and($child->media()->count())->toBe(0);

    Queue::assertPushed(ImportArtworkMediaJob::class, 1);

    (new ImportArtworkMediaJob($import->id))->handle(app(ArtworkMediaSynchronizer::class));

    $dispatchedJob = null;
    Queue::assertPushed(SyncArtworkMediaJob::class, 1);
    Queue::assertPushed(SyncArtworkMediaJob::class, function (SyncArtworkMediaJob $job) use ($child, &$dispatchedJob): bool {
        $dispatchedJob = $job;

        return $job->artworkId === $child->id;
    });

    expect($dispatchedJob)->toBeInstanceOf(SyncArtworkMediaJob::class);
    $dispatchedJob->handle(app(ArtworkMediaWriter::class));

    $media = $child->media()->firstOrFail();

    expect($parent->media()->count())->toBe(0)
        ->and($child->media()->count())->toBe(1)
        ->and($media->disk)->toBe('public')
        ->and($media->file_name)->toBe('JI0046-1.tif')
        ->and($media->getCustomProperty('original_filename'))->toBe('JI0046-1.jpg')
        ->and($media->getCustomProperty('source_disk'))->toBe('media-inbox')
        ->and($media->getCustomProperty('source_path'))->toBe('JI0046-1.jpg')
        ->and($media->conversions_disk)->toBe('conversions')
        ->and(Storage::disk('public')->exists($media->getPathRelativeToRoot()))->toBeTrue()
        ->and($media->getCustomProperty('source_size'))->toBe(Storage::disk('media-inbox')->size('JI0046-1.jpg'))
        ->and($media->getCustomProperty('source_last_modified'))->toBe(Storage::disk('media-inbox')->lastModified('JI0046-1.jpg'));
});

test('a queued import job waits for another run of the same import without failing', function (): void {
    $import = createArtworkImport([artworkCsvRow()]);
    $firstRun = $import->latestRun;
    $secondRun = app(ArtworkCsvSynchronizer::class)->createRun($firstRun->path, $import->file_name, import: $import);
    $job = new ProcessArtworkImportRunJob($secondRun);
    $middleware = $job->middleware()[0];

    expect($middleware)->toBeInstanceOf(WithoutOverlapping::class);

    /** @var WithoutOverlapping $middleware */
    $lock = Cache::lock($middleware->getLockKey($job), 90);
    expect($lock->get())->toBeTrue();

    $expectation = mock(Job::class)->shouldReceive('release');
    if ($expectation instanceof Expectation) {
        $expectation->once()->with(60);
    }
    $job->setJob(app(Job::class));

    try {
        $middleware->handle($job, fn (ProcessArtworkImportRunJob $job) => $job->handle(app(ArtworkCsvSynchronizer::class)));
        expect($secondRun->fresh()->status)->toBe(ArtworkImportRunStatus::Queued)
            ->and($firstRun->fresh()->status)->toBe(ArtworkImportRunStatus::Queued)
            ->and(Artwork::query()->count())->toBe(0);
    } finally {
        $lock->release();
    }

    $middleware->handle($job, fn (ProcessArtworkImportRunJob $job) => $job->handle(app(ArtworkCsvSynchronizer::class)));
    expect($secondRun->fresh()->status)->toBe(ArtworkImportRunStatus::Completed)
        ->and(Artwork::query()->count())->toBe(1);
});

test('a missing CSV source fails the run', function (): void {
    $import = createArtworkImport([artworkCsvRow()]);
    $run = $import->latestRun;
    Storage::disk('local')->delete($run->path);

    expect(fn () => app(ArtworkCsvSynchronizer::class)->applyRun($run))->toThrow(UnreadableImportSource::class);
    expect($run->fresh()->status)->toBe(ArtworkImportRunStatus::Failed)
        ->and($run->fresh()->finished_at)->not->toBeNull();
});

test('an import without a run fails without guessing a source file path', function (): void {
    $import = ArtworkImport::create(['file_name' => 'missing.csv']);

    expect(fn () => app(ArtworkCsvSynchronizer::class)->apply($import))->toThrow(RuntimeException::class, __('art::ui.validation.no_run_available'));
    expect($import->runs()->count())->toBe(0);
});

/** @param list<array<string, string>> $rows */
function createArtworkImport(array $rows, bool $deleteMissing = false, ?string $fileName = null): ArtworkImport
{
    $name = $fileName ?? fake()->uuid().'.csv';
    $path = 'artwork-imports/runs/'.$name;
    Storage::disk('local')->put($path, artworkCsv($rows));

    $import = ArtworkImport::firstOrCreate([
        'file_name' => $name,
    ]);

    $import->runs()->create([
        'file_name' => $name,
        'path' => $path,
        'disk' => 'local',
        'delete_missing' => $deleteMissing,
        'status' => ArtworkImportRunStatus::Queued,
    ]);

    return $import;
}

test('rejects zero, negative, and inverted creation years as row validation errors', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'Y-ZERO', 'od' => '0']),
        artworkCsvRow(['inventární číslo' => 'Y-NEG', 'od' => '-500']),
        artworkCsvRow(['inventární číslo' => 'Y-INV', 'od' => '1980', 'do' => '1970']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result)->toMatchArray(['rows' => 3, 'created' => 0, 'failed' => 3])
        ->and($import->latestRun->fresh()->errors()->count())->toBe(3);
});

test('stores unrecognized or non-numeric measurement values in measurement_note', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'M-BAD-NUM', 'rozměry' => 'v=abc']),
        artworkCsvRow(['inventární číslo' => 'M-BAD-FMT', 'rozměry' => 'průměr 30']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);
    $first = Artwork::query()->where('identifier', 'M-BAD-NUM')->firstOrFail();
    $second = Artwork::query()->where('identifier', 'M-BAD-FMT')->firstOrFail();

    expect($result)->toMatchArray(['rows' => 2, 'created' => 2, 'failed' => 0])
        ->and($first->measurements)->toBeEmpty()
        ->and($first->getTranslations('measurement_note'))->toBe(['cs' => 'v=abc'])
        ->and($second->measurements)->toBeEmpty()
        ->and($second->getTranslations('measurement_note'))->toBe(['cs' => 'průměr 30']);
});

test('preserves manually linked person-only authors when CSV autor column is empty', function () {
    $person = Person::factory()->create();
    $artwork = Artwork::factory()->csvImport()->create(['identifier' => 'F-PERSON']);
    $personAuthor = $artwork->authors()->create([
        'label' => null,
        'person_id' => $person->id,
        'sort_order' => 0,
    ]);
    $labelAuthor = $artwork->authors()->create([
        'label' => 'Old CSV Author',
        'person_id' => null,
        'sort_order' => 1,
    ]);

    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-PERSON', 'autor' => '']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result)->toMatchArray(['updated' => 1, 'failed' => 0])
        ->and(ArtworkAuthor::find($personAuthor->id))->not->toBeNull()
        ->and(ArtworkAuthor::find($labelAuthor->id))->toBeNull();
});

test('deduplicates mapped enum values when synonyms appear in the same cell', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'F-DEDUP',
            'druh' => 'fotografie; pozitiv',
            'materiál' => 'papír; papír',
            'technika' => 'fotografie; fotografie',
        ]),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);
    $artwork = Artwork::query()->where('identifier', 'F-DEDUP')->firstOrFail();

    expect($result)->toMatchArray(['created' => 1, 'failed' => 0])
        ->and($artwork->work_types->all())->toBe([WorkType::Photograph])
        ->and($artwork->mediums->all())->toBe([Medium::Paper])
        ->and($artwork->techniques->all())->toBe([Technique::Photography]);
});

test('preserves zero depth in dimensions and accepts š. width abbreviation', function () {
    $import = createArtworkImport([
        artworkCsvRow([
            'inventární číslo' => 'F-ZERO-DEPTH',
            'rozměry' => '68 x 90 x 0 cm',
        ]),
        artworkCsvRow([
            'inventární číslo' => 'F-WIDTH-DOT',
            'rozměry' => 'š.=42,5 cm',
        ]),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);
    $zeroDepth = Artwork::query()->where('identifier', 'F-ZERO-DEPTH')->firstOrFail();
    $widthDot = Artwork::query()->where('identifier', 'F-WIDTH-DOT')->firstOrFail();

    expect($result)->toMatchArray(['created' => 2, 'failed' => 0])
        ->and($zeroDepth->measurements)->toHaveCount(3)
        ->and($zeroDepth->measurements[2]->type)->toBe(MeasurementType::Depth)
        ->and($zeroDepth->measurements[2]->value)->toBe(0.0)
        ->and($zeroDepth->measurements[2]->unit)->toBe(MeasurementUnit::Cm)
        ->and($widthDot->measurements)->toHaveCount(1)
        ->and($widthDot->measurements[0]->type)->toBe(MeasurementType::Width)
        ->and($widthDot->measurements[0]->value)->toBe(42.5);
});

test('truncates oversized identifiers when recording row errors without aborting the run', function () {
    $longIdentifier = \str_repeat('A', 300);
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => $longIdentifier, 'materiál' => 'unknown-material']),
        artworkCsvRow(['inventární číslo' => 'F-AFTER-LONG']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);
    $error = $import->latestRun->fresh()->errors()->firstOrFail();

    expect($result)->toMatchArray(['rows' => 2, 'created' => 1, 'failed' => 1])
        ->and($import->latestRun->fresh()->status)->toBe(ArtworkImportRunStatus::CompletedWithErrors)
        ->and(\mb_strlen((string) $error->identifier))->toBe(255)
        ->and(Artwork::query()->where('identifier', 'F-AFTER-LONG')->exists())->toBeTrue();
});

test('reports physical CSV row numbers even when blank rows precede an invalid row', function () {
    $csv = \implode(',', \array_keys(artworkCsvRow()))."\n"
        .\implode(',', \array_values(artworkCsvRow(['inventární číslo' => 'F-ROW-2'])))."\n"
        ."\n"
        .",,,,,,,,,,,,,\n"
        .\implode(',', \array_values(artworkCsvRow(['inventární číslo' => 'F-ROW-5', 'materiál' => 'unknown-material'])))."\n";

    $path = 'artwork-imports/runs/blank-lines.csv';
    Storage::disk('local')->put($path, $csv);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $run = $synchronizer->createRun($path, 'blank-lines.csv');
    $result = $synchronizer->applyRun($run);

    expect($result)->toMatchArray(['rows' => 2, 'created' => 1, 'failed' => 1])
        ->and($run->fresh()->errors()->firstOrFail()->row)->toBe(5);
});

test('does not delete stored CSV files when artwork import deletion is aborted', function () {
    $import = createArtworkImport([artworkCsvRow()]);
    $path = $import->latestRun->path;

    ArtworkImport::deleting(fn (): bool => false);

    try {
        expect($import->delete())->toBeFalse()
            ->and(Storage::disk('local')->exists($path))->toBeTrue();
    } finally {
        ArtworkImport::flushEventListeners();
        ArtworkImport::clearBootedModels();
    }
});

test('fires ArtworkAuthor deleted events when CSV authors are removed on re-import', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-OBS', 'autor' => 'Author One; Author Two']),
    ]);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $synchronizer->apply($import);

    $deletedLabels = [];
    Event::listen('eloquent.deleted: '.ArtworkAuthor::class, function (ArtworkAuthor $author) use (&$deletedLabels): void {
        $deletedLabels[] = $author->label;
    });

    $v2Path = 'artwork-imports/runs/v2-obs.csv';
    Storage::disk('local')->put($v2Path, artworkCsv([
        artworkCsvRow(['inventární číslo' => 'F-OBS', 'autor' => 'Author One']),
    ]));
    $run2 = $synchronizer->createRun($v2Path, $import->file_name, import: $import);
    $synchronizer->applyRun($run2);

    expect($deletedLabels)->toBe(['Author Two']);
});

test('caches collection lookups within an import run instead of querying per row', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-C1', 'sbírka ' => 'Shared Collection']),
        artworkCsvRow(['inventární číslo' => 'F-C2', 'sbírka ' => 'Shared Collection']),
        artworkCsvRow(['inventární číslo' => 'F-C3', 'sbírka ' => 'Shared Collection']),
    ]);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    $collectionTitleLookups = \array_filter(
        DB::getQueryLog(),
        fn (array $query): bool => \str_contains($query['query'], 'from "collections"') && \str_contains($query['query'], 'title'),
    );

    DB::disableQueryLog();

    expect($result)->toMatchArray(['created' => 3, 'failed' => 0])
        ->and(\count($collectionTitleLookups))->toBeLessThanOrEqual(2);
});

test('TranslatableMessage safely handles translation group keys and untrusted art:: parameter values', function () {
    $message = new TranslatableMessage('art::ui.validation.unknown_value_in_column', [
        'value' => 'art::ui.fields',
        'column' => 'materiál',
    ]);

    $nested = new TranslatableMessage('art::ui.validation.identifier_already_belongs_to_other_import', [
        'identifier' => 'F-1',
        'import' => new TranslatableMessage('art::ui.validation.another_import'),
    ]);

    expect(TranslatableMessage::translate($message->toJson(), 'en'))->toContain('art::ui.fields')
        ->and(TranslatableMessage::translate('art::ui.fields', 'en'))->toBe('art::ui.fields')
        ->and(TranslatableMessage::translate('validation', 'en'))->toBe('validation')
        ->and(TranslatableMessage::translate($nested->toJson(), 'en'))->toContain(__('art::ui.validation.another_import', [], 'en'));
});

test('ProcessArtworkImportRunJob marks running run as failed and uses default queue settings', function () {
    $import = createArtworkImport([artworkCsvRow()]);
    $run = $import->latestRun;
    $run->update(['status' => ArtworkImportRunStatus::Running]);

    $job = new ProcessArtworkImportRunJob($run);
    $job->failed(new RuntimeException('Job timed out'));

    expect($run->fresh()->status)->toBe(ArtworkImportRunStatus::Failed)
        ->and(config('queue.connections.database.retry_after'))->toBe(90)
        ->and(config('queue.connections.redis.retry_after'))->toBe(90)
        ->and(config('queue.connections.beanstalkd.retry_after'))->toBe(90)
        ->and($job->connection)->toBeNull()
        ->and($job->timeout)->toBe(60);
});

test('ownership collision does not create orphaned collection rows', function () {
    $firstImport = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-OWNED', 'sbírka ' => 'Original Collection']),
    ], fileName: 'first.csv');

    app(ArtworkCsvSynchronizer::class)->apply($firstImport);

    $secondImport = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-OWNED', 'sbírka ' => 'Orphaned Collection']),
    ], fileName: 'second.csv');

    $result = app(ArtworkCsvSynchronizer::class)->apply($secondImport);

    expect($result)->toMatchArray(['rows' => 1, 'created' => 0, 'updated' => 0, 'failed' => 1])
        ->and(Collection::query()->where('title->cs', 'Orphaned Collection')->exists())->toBeFalse();
});

test('accepts "rozměry (výška x šířka)" header alias instead of "rozměry"', function () {
    $row = artworkCsvRow([
        'inventární číslo' => 'F-ALIAS',
        'rozměry' => '42 x 54 cm',
    ]);
    $headers = \array_map(
        fn (string $header): string => $header === 'rozměry' ? 'rozměry (výška x šířka)' : $header,
        \array_keys($row),
    );

    $stream = \fopen('php://temp', 'r+');
    \fputcsv($stream, $headers, escape: '');
    \fputcsv($stream, \array_values($row), escape: '');
    \rewind($stream);
    $csv = \stream_get_contents($stream);
    \fclose($stream);

    $path = 'artwork-imports/runs/alias-header.csv';
    Storage::disk('local')->put($path, $csv);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $run = $synchronizer->createRun($path, 'alias-header.csv');
    $result = $synchronizer->applyRun($run);
    $artwork = Artwork::query()->where('identifier', 'F-ALIAS')->firstOrFail();

    expect($result)->toMatchArray(['rows' => 1, 'created' => 1, 'failed' => 0])
        ->and($artwork->measurements)->toHaveCount(2)
        ->and($artwork->measurements[0]->type)->toBe(MeasurementType::Height)
        ->and($artwork->measurements[0]->value)->toBe(42.0)
        ->and($artwork->measurements[1]->type)->toBe(MeasurementType::Width)
        ->and($artwork->measurements[1]->value)->toBe(54.0);
});

test('stores descriptive measurement values in measurement_note while keeping numeric measurements', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'F-VAR-1', 'rozměry' => 'různé rozměry']),
        artworkCsvRow(['inventární číslo' => 'F-VAR-2', 'rozměry' => '50 x 40 cm; bez rámu']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);
    $first = Artwork::query()->where('identifier', 'F-VAR-1')->firstOrFail();
    $second = Artwork::query()->where('identifier', 'F-VAR-2')->firstOrFail();

    expect($result)->toMatchArray(['rows' => 2, 'created' => 2, 'failed' => 0])
        ->and($first->measurements)->toBeEmpty()
        ->and($first->getTranslations('measurement_note'))->toBe(['cs' => 'různé rozměry'])
        ->and($second->measurements)->toHaveCount(2)
        ->and($second->getTranslations('measurement_note'))->toBe(['cs' => 'bez rámu']);
});

test('rejects CSV containing both rozměry and its alias rozměry (výška x šířka)', function () {
    $row = artworkCsvRow(['inventární číslo' => 'F-CONFLICT', 'rozměry' => '42 x 54 cm']);
    $headers = [...\array_keys($row), 'rozměry (výška x šířka)'];
    $values = [...\array_values($row), ''];

    $stream = \fopen('php://temp', 'r+');
    \fputcsv($stream, $headers, escape: '');
    \fputcsv($stream, $values, escape: '');
    \rewind($stream);
    $csv = \stream_get_contents($stream);
    \fclose($stream);

    $path = 'artwork-imports/runs/conflicting-headers.csv';
    Storage::disk('local')->put($path, $csv);

    expect(fn () => app(ArtworkCsvSynchronizer::class)->createRun($path, 'conflicting-headers.csv'))
        ->toThrow(InvalidArgumentException::class);
});

test('preserves unicode characters and prime marks in slugs like the original Lidice importer', function () {
    $import = createArtworkImport([
        artworkCsvRow(['inventární číslo' => 'D0079/a']),
        artworkCsvRow(['inventární číslo' => 'D0079/a´']),
        artworkCsvRow(['inventární číslo' => 'LŽ0024/d']),
        artworkCsvRow(['inventární číslo' => 'LŽ0024/d´']),
    ]);

    $result = app(ArtworkCsvSynchronizer::class)->apply($import);

    expect($result)->toMatchArray(['rows' => 4, 'created' => 4, 'failed' => 0])
        ->and(Artwork::query()->pluck('slug')->sort()->values()->all())->toBe([
            'CZE:LM.D0079-a',
            'CZE:LM.D0079-a´',
            'CZE:LM.LŽ0024-d',
            'CZE:LM.LŽ0024-d´',
        ]);
});

/** @param array<string, string> $overrides @return array<string, string> */
function artworkCsvRow(array $overrides = []): array
{
    return array_replace([
        'inventární číslo' => 'F-001',
        'autor' => 'autor neznámý',
        'název' => 'Untitled',
        'datace' => '',
        'rozměry' => '',
        'druh' => 'pozitiv',
        'materiál' => 'papír',
        'technika' => 'fotografie',
        'způsob akvizice' => '',
        'rok akvizice' => '',
        'lokace' => 'Lidice muzeum',
        'sbírka ' => 'Photography',
        'od' => '',
        'do' => '',
    ], $overrides);
}

/** @param list<array<string, string>> $rows */
function artworkCsv(array $rows): string
{
    $stream = fopen('php://temp', 'r+');
    fputcsv($stream, array_keys(artworkCsvRow()), escape: '');

    foreach ($rows as $row) {
        fputcsv($stream, array_values($row), escape: '');
    }

    rewind($stream);
    $contents = stream_get_contents($stream);
    fclose($stream);

    return $contents;
}
