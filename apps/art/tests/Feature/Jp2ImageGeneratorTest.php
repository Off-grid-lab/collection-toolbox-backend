<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Support\MediaLibrary\Jp2ImageGenerator;
use PHPUnit\Framework\Assert;
use Spatie\MediaLibrary\Conversions\ImageGenerators\ImageGeneratorFactory;

uses(RefreshDatabase::class);

function jp2TestDir(): string
{
    return storage_path('framework/testing/jp2-generator');
}

beforeEach(function (): void {
    $tempDir = jp2TestDir();

    if (File::isDirectory($tempDir)) {
        File::deleteDirectory($tempDir);
    }

    File::makeDirectory($tempDir, 0755, true);
});

afterEach(function (): void {
    $tempDir = jp2TestDir();

    if (File::isDirectory($tempDir)) {
        File::deleteDirectory($tempDir);
    }
});

test('jp2 image generator supports jp2 extensions and mime types', function (): void {
    $generator = app(Jp2ImageGenerator::class);

    expect($generator->canHandleExtension('jp2'))->toBeTrue()
        ->and($generator->canHandleExtension('j2k'))->toBeTrue()
        ->and($generator->canHandleExtension('tif'))->toBeTrue()
        ->and($generator->canHandleExtension('tiff'))->toBeTrue()
        ->and($generator->canHandleExtension('jpg'))->toBeFalse()
        ->and($generator->canHandleExtension('png'))->toBeFalse();

    expect($generator->canHandleMime('image/jp2'))->toBeTrue()
        ->and($generator->canHandleMime('image/jpeg2000'))->toBeTrue()
        ->and($generator->canHandleMime('image/tiff'))->toBeTrue()
        ->and($generator->canHandleMime('image/jpeg'))->toBeFalse()
        ->and($generator->canHandleMime('image/png'))->toBeFalse();
});

test('image generator factory resolves Jp2ImageGenerator for jp2 media', function (): void {
    $generator = app(Jp2ImageGenerator::class);

    if (! $generator->requirementsAreInstalled()) {
        Assert::markTestSkipped('ImageMagick with JP2 support (magick, convert, or php-imagick) is not available.');
    }

    $artwork = Artwork::factory()->create();

    $jp2Path = jp2TestDir().'/sample.jp2';
    createDummyJp2File($jp2Path);

    if (! File::exists($jp2Path)) {
        Assert::markTestSkipped('Unable to generate dummy JP2 image in test environment.');
    }

    $media = $artwork->addMedia($jp2Path)
        ->preservingOriginal()
        ->toMediaCollection('images');

    $resolvedGenerator = ImageGeneratorFactory::forMedia($media);

    expect($resolvedGenerator)->toBeInstanceOf(Jp2ImageGenerator::class);
});

test('jp2 image generator converts jp2 file to png preview', function (): void {
    $generator = app(Jp2ImageGenerator::class);

    if (! $generator->requirementsAreInstalled()) {
        Assert::markTestSkipped('No ImageMagick utility (magick, convert, or php-imagick) available.');
    }

    $jp2Path = jp2TestDir().'/test_image.jp2';
    createDummyJp2File($jp2Path);

    if (! File::exists($jp2Path)) {
        Assert::markTestSkipped('Unable to generate dummy JP2 image in test environment.');
    }

    $converted = $generator->convert($jp2Path);

    expect($converted)->not->toBeNull()
        ->and(File::exists($converted))->toBeTrue()
        ->and(File::extension($converted))->toBe('png')
        ->and(filesize($converted))->toBeGreaterThan(0);

    // Calling convert again returns existing preview without re-generating
    $convertedAgain = $generator->convert($jp2Path);
    expect($convertedAgain)->toBe($converted);
});

function createDummyJp2File(string $targetPath): void
{
    $tempJpg = sys_get_temp_dir().'/dummy_'.uniqid().'.jpg';
    $img = \imagecreatetruecolor(20, 20);
    \imagefill($img, 0, 0, \imagecolorallocate($img, 120, 180, 240));
    \imagejpeg($img, $tempJpg);

    if (\trim((string) \exec('which magick')) !== '') {
        \exec('magick '.\escapeshellarg($tempJpg).' '.\escapeshellarg($targetPath).' 2>/dev/null');
    }

    if (! File::exists($targetPath) && \trim((string) \exec('which sips')) !== '') {
        \exec('sips -s format jp2 '.\escapeshellarg($tempJpg).' --out '.\escapeshellarg($targetPath).' 2>/dev/null');
    }

    if (File::exists($tempJpg)) {
        @File::delete($tempJpg);
    }
}
