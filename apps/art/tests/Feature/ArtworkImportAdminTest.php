<?php

namespace Metafori\Art\Tests\Feature;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Enums\ArtworkMediaImportStatus;
use Metafori\Art\Filament\Components\RunErrorsTable;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\CreateArtworkImport;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\ViewArtworkImport;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\ArtworksRelationManager;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\RunsRelationManager;
use Metafori\Art\Filament\Resources\ArtworkImports\Schemas\ArtworkImportForm;
use Metafori\Art\Lidice\Services\ArtworkCsvSynchronizer;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Core\Enums\Role as RoleEnum;
use Metafori\Core\Models\User;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Role::create(['name' => RoleEnum::Admin->value]);
    actingAs(User::factory()->admin()->create());
});

test('administrator can open the artwork import list and upload form', function () {
    get(route('filament.admin.resources.artwork-imports.index'))->assertSuccessful();
    get(route('filament.admin.resources.artwork-imports.create'))->assertSuccessful();
});

test('artwork import list shows upload button with custom label', function () {
    app()->setLocale('sk');

    get(route('filament.admin.resources.artwork-imports.index'))
        ->assertSuccessful()
        ->assertSee(__('art::ui.actions.upload'));
});

test('administrator can inspect an artwork import preview', function () {
    $import = ArtworkImport::create([
        'file_name' => 'photos.csv',
    ]);
    $run = $import->runs()->create([
        'file_name' => 'photos.csv',
        'path' => 'artwork-imports/runs/photos.csv',
        'disk' => 'local',
        'delete_missing' => true,
        'status' => ArtworkImportRunStatus::Completed,
        'result' => ['rows' => 1, 'created' => 1, 'updated' => 0, 'deleted' => 0, 'failed' => 0],
    ]);

    get(route('filament.admin.resources.artwork-imports.view', $import))
        ->assertSuccessful()
        ->assertSee('photos.csv');

    Livewire::test(RunsRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$run]);
});

test('administrator can upload a csv via wizard and generate an import run', function () {
    $csv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-001,autor neznámý,Lidice,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    Livewire::test(CreateArtworkImport::class)
        ->fillForm([
            'path' => UploadedFile::fake()->createWithContent('photos.csv', $csv),
            'delete_missing' => false,
        ])
        ->goToNextWizardStep()
        ->assertSee('photos.csv')
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $import = ArtworkImport::query()->firstOrFail();
    $run = $import->latestRun;

    expect($import->file_name)->toBe('photos.csv')
        ->and($run)->not->toBeNull()
        ->and($run->status)->toBeIn([ArtworkImportRunStatus::Queued, ArtworkImportRunStatus::Completed])
        ->and($run->result)->toMatchArray(['rows' => 1, 'created' => 1, 'failed' => 0])
        ->and(Artwork::where('identifier', 'F-001')->exists())->toBeTrue();
});

test('administrator can edit an artwork import to replace the csv file', function () {
    $initialCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-001,autor neznámý,First Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    $updatedCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-002,autor neznámý,Replaced Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    $import = ArtworkImport::create([
        'file_name' => 'initial.csv',
    ]);
    $run1 = $import->runs()->create([
        'file_name' => 'initial.csv',
        'path' => 'artwork-imports/runs/initial.csv',
        'disk' => 'local',
        'delete_missing' => false,
        'status' => ArtworkImportRunStatus::Completed,
    ]);
    Storage::disk('local')->put('artwork-imports/runs/initial.csv', $initialCsv);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('updated.csv', $updatedCsv),
        ])
        ->assertHasNoActionErrors();

    $import->refresh();
    $latestRun = $import->latestRun;

    expect($import->file_name)->toBe('updated.csv')
        ->and($latestRun)->not->toBeNull()
        ->and($latestRun->status)->toBe(ArtworkImportRunStatus::Completed)
        ->and(Artwork::where('identifier', 'F-002')->exists())->toBeTrue();
});

test('administrator can trigger a run from view import header action', function () {
    $import = ArtworkImport::create(['file_name' => 'manual.csv']);
    $csv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-MANUAL,autor neznámý,Manual Run Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    $path = 'artwork-imports/runs/manual.csv';
    Storage::disk('local')->put($path, $csv);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $initialRun = $synchronizer->createRun($path, 'manual.csv', import: $import);
    $initialRun->update(['status' => ArtworkImportRunStatus::Completed]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction('run')
        ->assertNotified();

    $import->refresh();
    $latestRun = $import->latestRun;

    expect($latestRun->id)->not->toBe($initialRun->id)
        ->and($latestRun->status)->toBe(ArtworkImportRunStatus::Completed)
        ->and(Artwork::where('identifier', 'F-MANUAL')->exists())->toBeTrue();
});

test('artworks relation manager renders related artworks', function () {
    $import = ArtworkImport::create([
        'file_name' => 'photos.csv',
    ]);

    $artwork = Artwork::factory()->create(['identifier' => 'ART-123']);
    $import->artworks()->save($artwork);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$artwork])
        ->assertSee('ART-123');
});

test('wizard step 1 rejects upload with invalid or missing csv headers', function () {
    $badCsv = "inventární číslo,autor,název\nF-001,autor,Název\n";

    Livewire::test(CreateArtworkImport::class)
        ->fillForm([
            'path' => UploadedFile::fake()->createWithContent('invalid.csv', $badCsv),
        ])
        ->goToNextWizardStep()
        ->assertHasFormErrors(['path']);
});

test('conflict with another import is detected on the fly during import run', function () {
    $firstImport = ArtworkImport::create(['file_name' => 'first.csv']);
    $existingArtwork = Artwork::factory()->csvImport()->create(['identifier' => 'F-DUP']);
    $firstImport->artworks()->save($existingArtwork);

    $csv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-DUP,autor neznámý,Conflict Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    Livewire::test(CreateArtworkImport::class)
        ->fillForm([
            'path' => UploadedFile::fake()->createWithContent('second.csv', $csv),
        ])
        ->goToNextWizardStep()
        ->call('create')
        ->assertHasNoFormErrors();

    $secondImport = ArtworkImport::where('file_name', 'second.csv')->firstOrFail();
    $run = $secondImport->latestRun;

    expect($run->status)->toBe(ArtworkImportRunStatus::Failed)
        ->and($run->error)->toContain(__('art::ui.validation.identifier_already_belongs_to_other_import', [
            'identifier' => 'F-DUP',
            'import' => 'first.csv',
        ]));
});

test('administrator can edit an artwork import settings without replacing the csv file', function () {
    Storage::fake('media-inbox');
    Storage::disk('media-inbox')->makeDirectory('new-dir');

    $import = ArtworkImport::create([
        'file_name' => 'settings_test.csv',
        'storage_directory' => 'old-dir',
        'delete_missing' => false,
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'storage_directory' => 'new-dir',
            'delete_missing' => true,
        ])
        ->assertHasNoActionErrors();

    $import->refresh();

    expect($import->storage_directory)->toBe('new-dir')
        ->and($import->delete_missing)->toBeTrue()
        ->and($import->file_name)->toBe('settings_test.csv');
});

test('wizard detects existing import filename match and pre-fills settings before user edits them', function () {
    Storage::fake('media-inbox');
    Storage::disk('media-inbox')->makeDirectory('custom-photos');
    Storage::disk('media-inbox')->makeDirectory('modified-dir');

    $existingImport = ArtworkImport::create([
        'file_name' => 'matching.csv',
        'storage_directory' => 'custom-photos',
        'delete_missing' => true,
    ]);

    $csv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-MATCH,autor neznámý,Match Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    Livewire::test(CreateArtworkImport::class)
        ->fillForm([
            'path' => UploadedFile::fake()->createWithContent('matching.csv', $csv),
        ])
        ->goToNextWizardStep()
        ->assertFormSet([
            'storage_directory' => 'custom-photos',
            'delete_missing' => true,
        ])
        ->fillForm([
            'storage_directory' => 'modified-dir',
            'delete_missing' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $existingImport->refresh();
    $latestRun = $existingImport->latestRun;

    expect($existingImport->storage_directory)->toBe('modified-dir')
        ->and($existingImport->delete_missing)->toBeFalse()
        ->and($latestRun)->not->toBeNull()
        ->and($latestRun->storage_directory)->toBe('modified-dir')
        ->and($latestRun->delete_missing)->toBeFalse();
});

test('settings are copied to import run and visible to user in run table and infolist', function () {
    $import = ArtworkImport::create([
        'file_name' => 'historical.csv',
        'storage_directory' => 'historical-archive',
        'delete_missing' => true,
    ]);

    $csv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-HIST,autor neznámý,Historical Title,,,pozitiv,papír,fotografie,,,Lidice muzeum,Photography,,\n";

    $path = 'artwork-imports/runs/historical.csv';
    Storage::disk('local')->put($path, $csv);

    $synchronizer = app(ArtworkCsvSynchronizer::class);
    $run = $synchronizer->createRun(
        path: $path,
        originalFileName: 'historical.csv',
        import: $import,
    );

    expect($run->storage_directory)->toBe('historical-archive')
        ->and($run->delete_missing)->toBeTrue();

    // Now edit the import's settings to different values
    $import->update([
        'storage_directory' => 'new-archive',
        'delete_missing' => false,
    ]);

    // The run must retain the settings it was created with
    $run->refresh();
    expect($run->storage_directory)->toBe('historical-archive')
        ->and($run->delete_missing)->toBeTrue();

    // Runs relation manager displays the run
    Livewire::test(RunsRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$run]);
});

test('uploading a csv with missing headers on edit shows validation error instead of throwing 500', function () {
    $import = ArtworkImport::create([
        'file_name' => 'existing.csv',
    ]);

    // CSV missing "rozměry"
    $badCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka', 'od', 'do',
    ])."\nF-BAD,autor,Name,,,papír,foto,,,Lidice,Coll,,\n";

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('bad.csv', $badCsv),
        ])
        ->assertHasActionErrors(['path']);

    expect($import->fresh()->file_name)->toBe('existing.csv');
});

test('uploading a csv with missing headers on create shows validation error on wizard step 1', function () {
    $badCsv = "inventární číslo,autor,název\nF-BAD,autor,Name\n";

    Livewire::test(CreateArtworkImport::class)
        ->fillForm([
            'path' => UploadedFile::fake()->createWithContent('bad.csv', $badCsv),
        ])
        ->goToNextWizardStep()
        ->assertHasFormErrors(['path'])
        ->assertNoRedirect();

    expect(ArtworkImport::where('file_name', 'bad.csv')->exists())->toBeFalse();
});

test('run errors table renders paginated errors with row number, artwork id, and message', function () {
    $artwork = Artwork::factory()->create(['identifier' => 'ART-ERR-1']);

    $import = ArtworkImport::create([
        'file_name' => 'with_errors.csv',
    ]);
    $run = $import->runs()->create([
        'file_name' => 'with_errors.csv',
        'path' => 'artwork-imports/runs/with_errors.csv',
        'disk' => 'local',
        'delete_missing' => false,
        'status' => ArtworkImportRunStatus::CompletedWithErrors,
    ]);

    $error1 = $run->errors()->create([
        'row' => 2,
        'identifier' => 'ART-ERR-1',
        'artwork_id' => $artwork->id,
        'message' => 'Invalid year value',
    ]);
    $error2 = $run->errors()->create([
        'row' => 3,
        'identifier' => 'ART-NEW-2',
        'artwork_id' => null,
        'message' => 'Unknown material',
    ]);

    Livewire::test(RunErrorsTable::class, ['record' => $run])
        ->assertCanSeeTableRecords([$error1, $error2])
        ->assertSee('ART-ERR-1')
        ->assertSee('ART-NEW-2')
        ->assertSee('Invalid year value')
        ->assertSee('Unknown material');

    Livewire::test(RunsRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$run]);
});

test('rendering the run errors table does not persist errors from the result payload', function () {
    $import = ArtworkImport::create([
        'file_name' => 'legacy-errors.csv',
    ]);
    $run = $import->runs()->create([
        'file_name' => 'legacy-errors.csv',
        'path' => 'artwork-imports/runs/legacy-errors.csv',
        'disk' => 'local',
        'delete_missing' => false,
        'status' => ArtworkImportRunStatus::CompletedWithErrors,
        'result' => [
            'errors' => [[
                'row' => 2,
                'identifier' => 'ART-ERR-1',
                'artwork_id' => null,
                'message' => 'Invalid year value',
            ]],
        ],
    ]);

    Livewire::test(RunErrorsTable::class, ['record' => $run]);

    expect($run->errors()->exists())->toBeFalse();
});

test('saving an artwork import edit with a different csv filename renames the import and processes the new file', function () {
    $import = ArtworkImport::create([
        'file_name' => 'original.csv',
    ]);

    $validCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-DIFF,autor,Different Title,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('different.csv', $validCsv),
        ])
        ->assertHasNoActionErrors();

    $import->refresh();
    expect($import->file_name)->toBe('different.csv')
        ->and($import->latestRun)->not->toBeNull()
        ->and($import->latestRun->file_name)->toBe('different.csv')
        ->and($import->latestRun->status)->toBe(ArtworkImportRunStatus::Completed);
});

test('saving an artwork import edit with the same csv filename updates and processes the run', function () {
    $import = ArtworkImport::create([
        'file_name' => 'same.csv',
    ]);

    $validCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-SAME,autor,Same Title,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('same.csv', $validCsv),
        ])
        ->assertHasNoActionErrors();

    $import->refresh();
    expect($import->file_name)->toBe('same.csv')
        ->and($import->latestRun)->not->toBeNull()
        ->and($import->latestRun->file_name)->toBe('same.csv')
        ->and($import->latestRun->status)->toBe(ArtworkImportRunStatus::Completed);
});

test('saving an artwork import edit without uploading a new csv updates settings', function () {
    $import = ArtworkImport::create([
        'file_name' => 'no_upload.csv',
        'delete_missing' => false,
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'delete_missing' => true,
        ])
        ->assertHasNoActionErrors();

    $import->refresh();
    expect($import->file_name)->toBe('no_upload.csv')
        ->and($import->delete_missing)->toBeTrue();
});

test('cancelling the edit modal does not save changes or queue an import run', function () {
    $import = ArtworkImport::create([
        'file_name' => 'original.csv',
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->mountAction(EditAction::class)
        ->assertActionMounted(EditAction::class)
        ->unmountAction()
        ->assertActionNotMounted();

    $import->refresh();
    expect($import->file_name)->toBe('original.csv')
        ->and($import->runs()->count())->toBe(0);
});

test('saving an artwork import edit with a filename belonging to another import fails validation', function () {
    ArtworkImport::create([
        'file_name' => 'already_taken.csv',
    ]);

    $import = ArtworkImport::create([
        'file_name' => 'current.csv',
    ]);

    $validCsv = implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-TAKEN,autor,Taken Title,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('already_taken.csv', $validCsv),
        ])
        ->assertHasActionErrors(['path']);

    expect($import->fresh()->file_name)->toBe('current.csv');
});

test('deleting an artwork import from view page removes the import, its runs, and stored CSV files', function () {
    Storage::fake('local');
    Storage::disk('local')->put('artwork-imports/runs/to_delete.csv', 'csv');

    $import = ArtworkImport::create([
        'file_name' => 'to_delete.csv',
    ]);
    $import->runs()->create([
        'file_name' => 'to_delete.csv',
        'path' => 'artwork-imports/runs/to_delete.csv',
        'disk' => 'local',
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(DeleteAction::class)
        ->assertRedirect();

    expect(ArtworkImport::find($import->id))->toBeNull()
        ->and(Storage::disk('local')->exists('artwork-imports/runs/to_delete.csv'))->toBeFalse();
});

test('failed update cleans up uploaded string path under artwork-imports/runs', function () {
    Storage::fake('local');
    $path = 'artwork-imports/runs/orphan-invalid.csv';
    Storage::disk('local')->put($path, "wrong,headers\n1,2\n");

    $import = ArtworkImport::create([
        'file_name' => 'existing.csv',
    ]);

    expect(fn () => ArtworkImportForm::handleUpdate($import, [
        'path' => $path,
        'uploaded_file_name' => 'existing.csv',
    ]))->toThrow(ValidationException::class);

    expect(Storage::disk('local')->exists($path))->toBeFalse();
});

test('failed update does not delete a CSV path already owned by an existing import run', function () {
    Storage::fake('local');
    $ownedPath = 'artwork-imports/runs/owned-by-other-run.csv';
    Storage::disk('local')->put($ownedPath, "wrong,headers\n1,2\n");

    $otherImport = ArtworkImport::create([
        'file_name' => 'other.csv',
    ]);
    $otherImport->runs()->create([
        'file_name' => 'other.csv',
        'path' => $ownedPath,
        'disk' => 'local',
        'status' => ArtworkImportRunStatus::Completed,
    ]);

    $import = ArtworkImport::create([
        'file_name' => 'current.csv',
    ]);

    expect(fn () => ArtworkImportForm::handleUpdate($import, [
        'path' => $ownedPath,
        'uploaded_file_name' => 'other.csv',
    ]))->toThrow(ValidationException::class);

    expect(Storage::disk('local')->exists($ownedPath))->toBeTrue();
});

test('edit action rejects client-supplied string file paths via preventFilePathTampering', function () {
    Storage::fake('local');
    $validCsv = \implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-TAMPER,autor,Tampered,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";
    Storage::disk('local')->put('artwork-imports/runs/existing.csv', $validCsv);

    $import = ArtworkImport::create([
        'file_name' => 'current.csv',
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => ['tampered-key' => 'artwork-imports/runs/existing.csv'],
        ])
        ->assertHasActionErrors(['path']);

    expect($import->runs()->count())->toBe(0);
});

test('artwork import uses configured default filesystem disk instead of hardcoded local', function () {
    config()->set('filesystems.default', 's3');
    Storage::fake('s3');
    Queue::fake();

    $validCsv = \implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-S3,autor,S3 Artwork,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";

    $import = ArtworkImport::create([
        'file_name' => 's3-import.csv',
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction(EditAction::class, [
            'path' => UploadedFile::fake()->createWithContent('s3-import.csv', $validCsv),
        ])
        ->assertHasNoActionErrors();

    $run = $import->fresh()->latestRun;

    expect($run)->not->toBeNull()
        ->and($run->disk)->toBe('s3')
        ->and(Storage::disk('s3')->exists($run->path))->toBeTrue();
});

test('handleUpdate throws validation exception without saving settings when storing replacement CSV fails', function () {
    $import = ArtworkImport::create([
        'file_name' => 'original.csv',
        'delete_missing' => false,
    ]);

    $file = new class(__FILE__, 'replacement.csv', 'text/csv', null, true) extends UploadedFile
    {
        public function store($path = '', $options = []): string|false
        {
            return false;
        }
    };

    expect(fn () => ArtworkImportForm::handleUpdate($import, [
        'path' => $file,
        'delete_missing' => true,
    ]))->toThrow(ValidationException::class);

    $import->refresh();
    expect($import->file_name)->toBe('original.csv')
        ->and($import->delete_missing)->toBeFalse()
        ->and($import->runs()->count())->toBe(0);
});

test('run now action shows danger notification when CSV file is missing and refreshes latestRun when queued', function () {
    Storage::fake('local');
    Queue::fake();

    $import = ArtworkImport::create([
        'file_name' => 'rerun-check.csv',
    ]);
    $failedRun = $import->runs()->create([
        'file_name' => 'rerun-check.csv',
        'path' => 'artwork-imports/runs/missing.csv',
        'disk' => 'local',
        'status' => ArtworkImportRunStatus::Completed,
    ]);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction('run')
        ->assertNotified()
        ->assertActionVisible('run');

    expect($import->runs()->count())->toBe(1);

    $validCsv = \implode(',', [
        'inventární číslo', 'autor', 'název', 'datace', 'rozměry', 'druh', 'materiál',
        'technika', 'způsob akvizice', 'rok akvizice', 'lokace', 'sbírka ', 'od', 'do',
    ])."\nF-RERUN,autor,Title,,,pozitiv,papír,fotografie,,,Lidice,Coll,,\n";
    Storage::disk('local')->put($failedRun->path, $validCsv);

    Livewire::test(ViewArtworkImport::class, ['record' => $import->getKey()])
        ->callAction('run')
        ->assertNotified(__('art::ui.notifications.run_queued'))
        ->assertActionHidden('run');

    expect($import->runs()->count())->toBe(2);
});

test('runs relation manager allows sorting by id ascending', function () {
    $import = ArtworkImport::create([
        'file_name' => 'sortable-runs.csv',
    ]);
    $run1 = $import->runs()->create([
        'file_name' => 'sortable-runs.csv',
        'path' => 'artwork-imports/runs/1.csv',
        'disk' => 'local',
        'status' => ArtworkImportRunStatus::Completed,
    ]);
    $run2 = $import->runs()->create([
        'file_name' => 'sortable-runs.csv',
        'path' => 'artwork-imports/runs/2.csv',
        'disk' => 'local',
        'status' => ArtworkImportRunStatus::Failed,
    ]);

    Livewire::test(RunsRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$run2, $run1], inOrder: true)
        ->sortTable('id', 'asc')
        ->assertCanSeeTableRecords([$run1, $run2], inOrder: true);
});

test('artworks relation manager shows and filters by media import status', function () {
    $import = ArtworkImport::create([
        'file_name' => 'media-status.csv',
    ]);
    $pendingArtwork = Artwork::factory()->create([
        'artwork_import_id' => $import->id,
        'identifier' => 'MS-1',
        'media_import_status' => ArtworkMediaImportStatus::Pending,
    ]);
    $completedArtwork = Artwork::factory()->create([
        'artwork_import_id' => $import->id,
        'identifier' => 'MS-2',
        'media_import_status' => ArtworkMediaImportStatus::Completed,
    ]);
    $failedArtwork = Artwork::factory()->create([
        'artwork_import_id' => $import->id,
        'identifier' => 'MS-3',
        'media_import_status' => ArtworkMediaImportStatus::Failed,
        'media_import_error' => 'Unsupported format',
    ]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $import,
        'pageClass' => ViewArtworkImport::class,
    ])
        ->assertCanSeeTableRecords([$pendingArtwork, $completedArtwork, $failedArtwork])
        ->assertTableColumnStateSet('media_import_status', ArtworkMediaImportStatus::Pending, record: $pendingArtwork)
        ->assertTableColumnStateSet('media_import_status', ArtworkMediaImportStatus::Completed, record: $completedArtwork)
        ->assertTableColumnStateSet('media_import_status', ArtworkMediaImportStatus::Failed, record: $failedArtwork)
        ->filterTable('media_import_status', ArtworkMediaImportStatus::Failed->value)
        ->assertCanSeeTableRecords([$failedArtwork])
        ->assertCanNotSeeTableRecords([$pendingArtwork, $completedArtwork]);
});
