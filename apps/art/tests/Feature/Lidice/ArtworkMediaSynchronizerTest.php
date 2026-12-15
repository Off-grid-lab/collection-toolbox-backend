<?php

namespace Metafori\Art\Tests\Feature\Lidice;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Metafori\Art\Enums\ArtworkMediaImportStatus;
use Metafori\Art\Lidice\Jobs\ImportArtworkMediaJob;
use Metafori\Art\Lidice\Jobs\SyncArtworkMediaJob;
use Metafori\Art\Lidice\Services\ArtworkMediaSynchronizer;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;
use Metafori\Art\Services\ArtworkMediaWriter;
use RuntimeException;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;

use function Pest\Laravel\artisan;
use function Pest\Laravel\mock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('media-inbox');
    Storage::fake('public');
    config([
        'art.media_inbox_disk' => 'media-inbox',
        'media-library.disk_name' => 'public',
        'media-library.conversions_disk_name' => 'public',
    ]);
});

function dummyImageBytes(): string
{
    $img = \imagecreatetruecolor(10, 10);
    \imagefill($img, 0, 0, \imagecolorallocate($img, 200, 100, 50));
    \ob_start();
    \imagejpeg($img);
    $bytes = (string) \ob_get_clean();
    \imagedestroy($img);

    return $bytes;
}

function putDummyImage(string $relativePath, string $disk = 'media-inbox'): void
{
    Storage::disk($disk)->put($relativePath, dummyImageBytes());
}

test('matches direct identifiers and ignores indexed images', function () {
    Queue::fake();

    $artwork1 = Artwork::factory()->create([
        'identifier' => 'D0001/a',
    ]);
    $artwork2 = Artwork::factory()->create([
        'identifier' => 'PL-00002',
    ]);

    putDummyImage('D0001-a.jpg');
    putDummyImage('D0001-a_1.jpg');
    putDummyImage('D0001-a_2.jpg');
    putDummyImage('PL-00002.jpg');
    putDummyImage('UNMATCHED_99.jpg');

    $import = ArtworkImport::create([
        'file_name' => 'test.csv',
    ]);
    $run = $import->runs()->create([
        'file_name' => 'test.csv',
        'path' => 'artwork-imports/test.csv',
        'disk' => 'local',
    ]);
    $import->artworks()->saveMany([$artwork1, $artwork2]);

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $result = $synchronizer->sync($import);

    expect($result['scanned_files'])->toBe(5)
        ->and($result['matched_files'])->toBe(2)
        ->and($result['artworks_updated'])->toBe(2)
        ->and($result['images_imported'])->toBe(2)
        ->and($artwork1->media()->count())->toBe(1)
        ->and($artwork2->media()->count())->toBe(1);

    $artwork1Media = $artwork1->media()->orderBy('order_column')->get();
    expect($artwork1Media)->toHaveCount(1);

    expect($run->fresh()->media_summary)->toMatchArray([
        'scanned_files' => 5,
        'matched_files' => 2,
        'artworks_updated' => 2,
        'images_imported' => 2,
        'skipped_existing' => 0,
    ]);
});

test('media synchronization is idempotent and skips already attached files', function () {
    Queue::fake();

    $artwork = Artwork::factory()->create([
        'identifier' => 'PL-00001',
    ]);

    putDummyImage('PL-00001.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);

    $firstRun = $synchronizer->sync();
    expect($firstRun['images_imported'])->toBe(1)
        ->and($firstRun['skipped_existing'])->toBe(0)
        ->and($artwork->media()->count())->toBe(1);

    $secondRun = $synchronizer->sync();
    expect($secondRun['images_imported'])->toBe(0)
        ->and($secondRun['skipped_existing'])->toBe(1)
        ->and($artwork->media()->count())->toBe(1);
});

test('handles missing media directory gracefully', function () {
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $result = $synchronizer->sync(null, 'non-existent-directory');

    expect($result['scanned_files'])->toBe(0)
        ->and($result['errors'])->not->toBeEmpty();
});

test('art:sync-media artisan command executes synchronization', function () {
    Queue::fake();

    Artwork::factory()->create([
        'identifier' => 'PL-00001',
    ]);

    putDummyImage('sub/PL-00001.jpg');

    artisan('art:sync-media --path=sub')
        ->assertSuccessful()
        ->expectsOutputToContain('Media synchronization complete.');
});

test('art:sync-media with queue flag dispatches ImportArtworkMediaJob', function () {
    Queue::fake();

    artisan('art:sync-media --queue --path=sub')
        ->assertSuccessful();

    Queue::assertPushed(ImportArtworkMediaJob::class, function (ImportArtworkMediaJob $job): bool {
        return $job->directory === 'sub';
    });
});

test('preserves archival jp2 originals on the managed media disk and delegates conversion to MediaLibrary', function () {
    Queue::fake();
    $artwork = Artwork::factory()->create(['identifier' => 'ARCHIVE']);
    putDummyImage('ARCHIVE.jp2');
    $synchronizer = app(ArtworkMediaSynchronizer::class);

    $result = $synchronizer->sync();
    $media = $artwork->media()->first();

    expect($result['images_imported'])->toBe(1)
        ->and($media->disk)->toBe('public')
        ->and($media->conversions_disk)->toBe('public')
        ->and($media->file_name)->toBe('ARCHIVE.jp2')
        ->and($media->getCustomProperty('source_disk'))->toBe('media-inbox')
        ->and($media->getCustomProperty('source_path'))->toBe('ARCHIVE.jp2')
        ->and(Storage::disk('media-inbox')->allFiles())->toBe(['ARCHIVE.jp2'])
        ->and(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()))->toBeTrue();
    Queue::assertPushed(PerformConversionsJob::class);
});

test('ingests images from a custom inbox disk onto managed media disk and writes conversions to a separate conversions disk', function () {
    config()->set('filesystems.disks.jp2-archive', ['driver' => 'local']);
    config()->set('filesystems.disks.image-server', ['driver' => 'local']);
    config()->set('filesystems.disks.conversions', ['driver' => 'local']);
    Storage::fake('jp2-archive');
    Storage::fake('image-server');
    Storage::fake('conversions');
    config()->set('art.media_inbox_disk', 'jp2-archive');
    config()->set('media-library.disk_name', 'image-server');
    config()->set('media-library.conversions_disk_name', 'conversions');
    config()->set('media-library.queue_conversions_by_default', false);

    $artwork = Artwork::factory()->create(['identifier' => 'ARCH/01']);
    putDummyImage('partition/2026/ARCH-01.jpg', 'jp2-archive');

    $result = app(ArtworkMediaSynchronizer::class)->sync();
    $media = $artwork->media()->firstOrFail();

    expect($result['images_imported'])->toBe(1)
        ->and($media->disk)->toBe('image-server')
        ->and($media->conversions_disk)->toBe('conversions')
        ->and($media->file_name)->toBe('ARCH-01.tif')
        ->and($media->getCustomProperty('original_filename'))->toBe('ARCH-01.jpg')
        ->and($media->getCustomProperty('source_path'))->toBe('partition/2026/ARCH-01.jpg')
        ->and(Storage::disk('jp2-archive')->allFiles())->toBe(['partition/2026/ARCH-01.jpg'])
        ->and(Storage::disk('image-server')->exists($media->getPathRelativeToRoot()))->toBeTrue()
        ->and($media->hasGeneratedConversion('thumb'))->toBeTrue()
        ->and($media->hasGeneratedConversion('web'))->toBeTrue()
        ->and(Storage::disk('conversions')->exists($media->getPathRelativeToRoot('thumb')))->toBeTrue()
        ->and(Storage::disk('conversions')->exists($media->getPathRelativeToRoot('web')))->toBeTrue();

    $managedOriginalPath = $media->getPathRelativeToRoot();
    $thumbPath = $media->getPathRelativeToRoot('thumb');
    $webPath = $media->getPathRelativeToRoot('web');

    $media->delete();

    expect(Storage::disk('jp2-archive')->exists('partition/2026/ARCH-01.jpg'))->toBeTrue()
        ->and(Storage::disk('image-server')->exists($managedOriginalPath))->toBeFalse()
        ->and(Storage::disk('conversions')->exists($thumbPath))->toBeFalse()
        ->and(Storage::disk('conversions')->exists($webPath))->toBeFalse();
});

test('matches identifiers with acute accents against apostrophe filenames', function () {
    Queue::fake();

    $artwork = Artwork::factory()->create([
        'identifier' => 'JI0053/a´',
    ]);

    putDummyImage("JI0053-a'.jpg");

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $result = $synchronizer->sync();

    expect($result['matched_files'])->toBe(1)
        ->and($artwork->media()->count())->toBe(1);

    $candidate = $synchronizer->findFileForIdentifier('JI0053/a´', $synchronizer->buildFileIndex());
    expect($candidate['name'])->toBe("JI0053-a'.jpg");
});

test('matches sub-identifiers with digits directly instead of treating them as media index', function () {
    Queue::fake();

    $artwork1 = Artwork::factory()->create(['identifier' => 'JI0046/1']);
    $artwork2 = Artwork::factory()->create(['identifier' => 'LM0001/a1']);

    putDummyImage('JI0046-1.jpg');
    putDummyImage('LM0001-a1.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $result = $synchronizer->sync();

    expect($result['matched_files'])->toBe(2)
        ->and($artwork1->media()->count())->toBe(1)
        ->and($artwork2->media()->count())->toBe(1);

    expect($artwork1->media()->first()->getCustomProperty('original_filename'))->toBe('JI0046-1.jpg')
        ->and($artwork2->media()->first()->getCustomProperty('original_filename'))->toBe('LM0001-a1.jpg');
});

test('deduplicates paired formats preferring archival extensions over preview images', function () {
    Artwork::factory()->create(['identifier' => 'JI0003/r']);

    putDummyImage('JI0003-r.jp2');
    putDummyImage('JI0003-r.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $candidate = $synchronizer->findFileForIdentifier('JI0003/r', $synchronizer->buildFileIndex());

    expect($candidate['name'])->toBe('JI0003-r.jp2');
});

test('matches identifiers without separator like LD0033', function () {
    Queue::fake();

    $artwork = Artwork::factory()->create(['identifier' => 'LD0033']);

    putDummyImage('LD0033.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $result = $synchronizer->sync();

    expect($result['matched_files'])->toBe(1)
        ->and($artwork->media()->count())->toBe(1);
});

test('media conversions are dispatched to conversions queue', function () {
    Queue::fake();

    putDummyImage('test_conversion.jpg');
    $imagePath = Storage::disk('media-inbox')->path('test_conversion.jpg');

    $artwork = Artwork::factory()->create(['identifier' => 'CONV001']);
    $artwork->addMedia($imagePath)->preservingOriginal()->toMediaCollection('images');

    Queue::assertPushed(PerformConversionsJob::class, function ($job): bool {
        return $job->queue === 'conversions';
    });
});

test('replaces changed file contents while keeping a single image and preserving source file', function () {
    config()->set('media-library.queue_conversions_by_default', false);
    $artwork = Artwork::factory()->create(['identifier' => 'CHANGED']);
    putDummyImage('CHANGED.jpg');
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $synchronizer->sync();
    $oldMedia = $artwork->media()->firstOrFail();
    $oldThumbPath = $oldMedia->getPathRelativeToRoot('thumb');
    $oldSourceSize = $oldMedia->getCustomProperty('source_size');
    expect(Storage::disk($oldMedia->conversions_disk)->exists($oldThumbPath))->toBeTrue();

    Storage::disk('media-inbox')->put('CHANGED.jpg', dummyImageBytes().'changed');

    $result = $synchronizer->sync();
    $newMedia = $artwork->media()->firstOrFail();

    expect($result['images_imported'])->toBe(1)
        ->and($artwork->media()->count())->toBe(1)
        ->and($newMedia->getKey())->not->toBe($oldMedia->getKey())
        ->and($newMedia->getCustomProperty('source_size'))->not->toBe($oldSourceSize)
        ->and(Storage::disk('media-inbox')->exists('CHANGED.jpg'))->toBeTrue()
        ->and(Storage::disk($oldMedia->conversions_disk)->exists($oldThumbPath))->toBeFalse()
        ->and(Storage::disk($newMedia->conversions_disk)->exists($newMedia->getPathRelativeToRoot('thumb')))->toBeTrue();
});

test('replaces file when last modified timestamp changes even with same size', function () {
    Queue::fake();
    $artwork = Artwork::factory()->create(['identifier' => 'TOUCHED']);
    putDummyImage('TOUCHED.jpg');
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $synchronizer->sync();
    $oldMedia = $artwork->media()->firstOrFail();
    $oldLastModified = $oldMedia->getCustomProperty('source_last_modified');

    \touch(Storage::disk('media-inbox')->path('TOUCHED.jpg'), $oldLastModified + 60);

    $result = $synchronizer->sync();
    $newMedia = $artwork->media()->firstOrFail();

    expect($result['images_imported'])->toBe(1)
        ->and($newMedia->getKey())->not->toBe($oldMedia->getKey())
        ->and($newMedia->getCustomProperty('source_last_modified'))->toBe($oldLastModified + 60);
});

test('does not synchronize other artwork for an empty import', function () {
    $artwork = Artwork::factory()->create(['identifier' => 'OTHER']);
    $import = ArtworkImport::create(['file_name' => 'empty.csv']);
    putDummyImage('OTHER.jpg');

    $result = app(ArtworkMediaSynchronizer::class)->sync($import);

    expect($result['images_imported'])->toBe(0)
        ->and($artwork->media()->count())->toBe(0);
});

test('fails an explicitly requested nonexistent import instead of synchronizing globally', function (int $importId) {
    $artwork = Artwork::factory()->create(['identifier' => 'OTHER']);
    putDummyImage('OTHER.jpg');

    artisan('art:sync-media', ['--import-id' => $importId])->assertFailed();
    expect($artwork->media()->count())->toBe(0);
    expect(fn () => (new ImportArtworkMediaJob($importId))->handle(app(ArtworkMediaSynchronizer::class)))
        ->toThrow(ModelNotFoundException::class);
})->with([999999, 0]);

test('uses the selected import storage directory', function () {
    Queue::fake();
    $import = ArtworkImport::create(['file_name' => 'partition.csv', 'storage_directory' => 'partition']);
    $artwork = Artwork::factory()->create(['identifier' => 'PARTITION', 'artwork_import_id' => $import->id]);
    putDummyImage('PARTITION.jpg');
    putDummyImage('partition/PARTITION.png');

    app(ArtworkMediaSynchronizer::class)->sync($import);

    $media = $artwork->media()->firstOrFail();
    expect($media->getCustomProperty('original_filename'))->toBe('PARTITION.png')
        ->and($media->getCustomProperty('source_path'))->toBe('partition/PARTITION.png');
});

test('does not interpret a child numeric identifier as a parent image index', function () {
    Queue::fake();
    $parent = Artwork::factory()->create(['identifier' => 'JI0046']);
    $child = Artwork::factory()->create(['identifier' => 'JI0046/1']);
    putDummyImage('JI0046-1.jpg');
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $index = $synchronizer->buildFileIndex();

    expect(app(ArtworkMediaWriter::class)->syncArtwork($parent, $synchronizer->findFileForIdentifier($parent->identifier, $index)))->toBe('missing');
    app(ArtworkMediaWriter::class)->syncArtwork($child, $synchronizer->findFileForIdentifier($child->identifier, $index));

    expect($parent->media()->count())->toBe(0)
        ->and($child->media()->count())->toBe(1);
});

test('selects one image deterministically across formats', function () {
    Queue::fake();
    $artwork = Artwork::factory()->create(['identifier' => 'ONE/a']);
    putDummyImage('ONE-a.jpg');
    putDummyImage('ONE-a.png');
    putDummyImage('ONE-a_1.jpg');
    config(['art.supported_extensions' => ['png', 'jpg']]);

    app(ArtworkMediaSynchronizer::class)->sync();

    expect($artwork->media()->count())->toBe(1)
        ->and($artwork->media()->first()->getCustomProperty('original_filename'))->toBe('ONE-a.png');
});

test('keeps old image files when replacement conversion dispatch fails', function () {
    Queue::fake();
    $artwork = Artwork::factory()->create(['identifier' => 'FAIL']);
    putDummyImage('FAIL.jpg');
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $synchronizer->sync();
    $oldMedia = $artwork->media()->firstOrFail();
    $oldPath = $oldMedia->getPathRelativeToRoot();
    Storage::disk('media-inbox')->put('FAIL.jpg', dummyImageBytes().'changed');
    mock(FileManipulator::class, function ($mock): void {
        $mock->shouldReceive('createDerivedFiles')->once()->andThrow(new RuntimeException('Conversion failed'));
    });

    $result = $synchronizer->sync();

    expect($result['errors'])->toHaveCount(1)
        ->and($artwork->media()->count())->toBe(1)
        ->and($artwork->media()->first()->getKey())->toBe($oldMedia->getKey())
        ->and(Storage::disk($oldMedia->disk)->exists($oldPath))->toBeTrue();
});

test('cleans newly generated conversions when the enclosing artwork transaction rolls back without deleting source file', function () {
    config()->set('media-library.queue_conversions_by_default', false);
    $artwork = Artwork::factory()->create(['identifier' => 'ROLLBACK']);
    putDummyImage('ROLLBACK.jpg');
    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $synchronizer->sync();
    $oldMedia = $artwork->media()->firstOrFail();
    $oldThumbPath = $oldMedia->getPathRelativeToRoot('thumb');
    Storage::disk('media-inbox')->put('ROLLBACK.jpg', dummyImageBytes().'changed');
    $newThumbPath = null;

    try {
        $artwork->getConnection()->transaction(function () use ($artwork, $synchronizer, &$newThumbPath): void {
            $file = $synchronizer->findFileForIdentifier($artwork->identifier, $synchronizer->buildFileIndex());
            app(ArtworkMediaWriter::class)->syncArtwork($artwork, $file);
            $newThumbPath = $artwork->media()->latest('id')->firstOrFail()->getPathRelativeToRoot('thumb');
            throw new RuntimeException('Rollback artwork row');
        });
    } catch (RuntimeException) {
    }

    expect($newThumbPath)->not->toBeNull()
        ->and($artwork->media()->count())->toBe(1)
        ->and(Storage::disk('media-inbox')->exists('ROLLBACK.jpg'))->toBeTrue()
        ->and(Storage::disk($oldMedia->conversions_disk)->exists($oldThumbPath))->toBeTrue()
        ->and(Storage::disk($oldMedia->conversions_disk)->exists($newThumbPath))->toBeFalse();
});

test('ImportArtworkMediaJob fans out SyncArtworkMediaJob per matched artwork and skips up-to-date media', function () {
    Queue::fake();
    $import = ArtworkImport::create(['file_name' => 'fanout.csv']);
    $artworkToSync = Artwork::factory()->create([
        'identifier' => 'SYNC-1',
        'artwork_import_id' => $import->id,
        'media_import_status' => ArtworkMediaImportStatus::Pending,
    ]);
    $artworkUpToDate = Artwork::factory()->create([
        'identifier' => 'SYNC-2',
        'artwork_import_id' => $import->id,
        'media_import_status' => ArtworkMediaImportStatus::Pending,
    ]);
    $artworkWithoutMedia = Artwork::factory()->create([
        'identifier' => 'NO-MEDIA',
        'artwork_import_id' => $import->id,
        'media_import_status' => ArtworkMediaImportStatus::Pending,
    ]);
    putDummyImage('SYNC-1.jpg');
    putDummyImage('SYNC-2.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $fileIndex = $synchronizer->buildFileIndex();
    app(ArtworkMediaWriter::class)->syncArtwork($artworkUpToDate, $synchronizer->findFileForIdentifier('SYNC-2', $fileIndex));

    $dispatched = (new ImportArtworkMediaJob($import->id))->handle($synchronizer);

    expect($dispatched)->toBe(1)
        ->and($artworkToSync->fresh()->media_import_status)->toBe(ArtworkMediaImportStatus::Pending)
        ->and($artworkUpToDate->fresh()->media_import_status)->toBe(ArtworkMediaImportStatus::Completed)
        ->and($artworkWithoutMedia->fresh()->media_import_status)->toBeNull();
    Queue::assertPushed(SyncArtworkMediaJob::class, 1);
    Queue::assertPushed(SyncArtworkMediaJob::class, fn (SyncArtworkMediaJob $job): bool => $job->artworkId === $artworkToSync->id);
});

test('SyncArtworkMediaJob tracks running, completed, and failed media import statuses', function () {
    Queue::fake();
    $artwork = Artwork::factory()->create([
        'identifier' => 'TRACK-1',
        'media_import_status' => ArtworkMediaImportStatus::Pending,
    ]);
    putDummyImage('TRACK-1.jpg');

    $synchronizer = app(ArtworkMediaSynchronizer::class);
    $file = $synchronizer->findFileForIdentifier('TRACK-1', $synchronizer->buildFileIndex());

    $seenRunningStatus = null;
    mock(ArtworkMediaWriter::class, function ($mock) use (&$seenRunningStatus): void {
        $mock->shouldReceive('syncArtwork')
            ->once()
            ->andReturnUsing(function (Artwork $model) use (&$seenRunningStatus): string {
                $seenRunningStatus = $model->fresh()->media_import_status;

                return 'imported';
            });
    });

    (new SyncArtworkMediaJob($artwork->id, $file))->handle(app(ArtworkMediaWriter::class));

    expect($seenRunningStatus)->toBe(ArtworkMediaImportStatus::Running)
        ->and($artwork->fresh()->media_import_status)->toBe(ArtworkMediaImportStatus::Completed)
        ->and($artwork->fresh()->media_import_error)->toBeNull();

    mock(ArtworkMediaWriter::class, function ($mock): void {
        $mock->shouldReceive('syncArtwork')
            ->once()
            ->andThrow(new RuntimeException('Corrupt image'));
    });

    $failingJob = new SyncArtworkMediaJob($artwork->id, $file);
    expect(fn () => $failingJob->handle(app(ArtworkMediaWriter::class)))->toThrow(RuntimeException::class, 'Corrupt image');

    expect($artwork->fresh()->media_import_status)->toBe(ArtworkMediaImportStatus::Failed)
        ->and($artwork->fresh()->media_import_error)->toBe('Corrupt image');

    $artwork->update(['media_import_status' => ArtworkMediaImportStatus::Running, 'media_import_error' => null]);
    $failingJob->failed(new RuntimeException('Timed out'));

    expect($artwork->fresh()->media_import_status)->toBe(ArtworkMediaImportStatus::Failed)
        ->and($artwork->fresh()->media_import_error)->toBe('Timed out');
});

test('SyncArtworkMediaJob ignores a deleted artwork without failing', function () {
    $file = [
        'disk' => 'media-inbox',
        'path' => 'MISSING.jpg',
        'name' => 'MISSING.jpg',
        'extension' => 'jpg',
    ];

    (new SyncArtworkMediaJob(999999, $file))->handle(app(ArtworkMediaWriter::class));

    expect(Artwork::query()->count())->toBe(0);
});
