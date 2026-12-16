<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Metafori\Art\Data\Measurement;
use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\Collection;
use Metafori\Core\Data\FuzzyDate;
use Metafori\Core\Enums\DatePrecision;
use Metafori\Core\Models\Person;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeader;

uses(RefreshDatabase::class);

it('retrieves artwork detail by slug with inline authors, thumbnail, and included collections with images', function () {
    Storage::fake('local');

    $artwork = Artwork::factory()->create([
        'slug' => 'starry-night',
        'identifier' => 'ART-001',
        'title' => ['en' => 'Starry Night', 'cs' => 'Hvězdná noc'],
        'dating' => ['en' => 'circa 1889', 'cs' => 'kolem 1889'],
        'description' => ['en' => 'A famous painting', 'cs' => 'Slavný obraz'],
        'work_types' => [WorkType::Painting],
        'object_types' => [ObjectType::Positive],
        'mediums' => [Medium::Canvas],
        'techniques' => [Technique::Oil],
        'acquisition_method' => AcquisitionMethod::Donation,
        'acquisition_date' => FuzzyDate::single('1941-01-01', DatePrecision::Year),
        'creation_date' => FuzzyDate::single('1889-06-01', DatePrecision::Year),
        'measurements' => [
            new Measurement(['type' => MeasurementType::Height, 'value' => 73.7, 'unit' => MeasurementUnit::Cm]),
            new Measurement(['type' => MeasurementType::Width, 'value' => 92.1, 'unit' => MeasurementUnit::Cm]),
        ],
    ]);

    $artwork->addMedia(UploadedFile::fake()->image('starry-night.jpg', 800, 600))
        ->toMediaCollection('images', 'local');

    $authorPerson = Person::factory()->create([
        'given_name' => 'Vincent',
        'family_name' => 'van Gogh',
    ]);

    ArtworkAuthor::factory()->create([
        'artwork_id' => $artwork->id,
        'person_id' => $authorPerson->id,
        'label' => 'Vincent van Gogh',
        'sort_order' => 1,
    ]);

    $collection = Collection::factory()->create([
        'title' => ['en' => 'Post-Impressionism Masterpieces', 'cs' => 'Postimpresionistická díla'],
    ]);
    $unpublishedCollection = Collection::factory()->unpublished()->create();

    $artwork->collections()->attach([$collection->id, $unpublishedCollection->id]);

    $response = withHeader('Accept-Language', 'en')
        ->getJson(route('artworks.show', ['artwork' => 'starry-night', 'include' => 'collections']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.api+json')
        ->assertJsonPath('data.id', (string) $artwork->id)
        ->assertJsonPath('data.type', 'artworks')
        ->assertJsonPath('data.attributes.slug', 'starry-night')
        ->assertJsonPath('data.attributes.identifier', 'ART-001')
        ->assertJsonPath('data.attributes.title', 'Starry Night')
        ->assertJsonPath('data.attributes.dating', 'circa 1889')
        ->assertJsonPath('data.attributes.description', 'A famous painting')
        ->assertJsonPath('data.attributes.work_types.0', [['value' => 'painting', 'label' => 'painting']])
        ->assertJsonPath('data.attributes.object_types.0', [['value' => 'positive', 'label' => 'positive']])
        ->assertJsonPath('data.attributes.mediums.0', [['value' => 'canvas', 'label' => 'canvas']])
        ->assertJsonPath('data.attributes.techniques.0', [['value' => 'oil', 'label' => 'oil']])
        ->assertJsonPath('data.attributes.acquisition_method', ['value' => 'donation', 'label' => 'donation'])
        ->assertJsonPath('data.attributes.acquisition_date', [
            'is_range' => false,
            'start' => ['date' => '1941-01-01', 'precision' => 'year'],
            'end' => ['date' => '1941-12-31', 'precision' => 'year'],
        ])
        ->assertJsonPath('data.attributes.creation_date', [
            'is_range' => false,
            'start' => ['date' => '1889-01-01', 'precision' => 'year'],
            'end' => ['date' => '1889-12-31', 'precision' => 'year'],
        ])
        ->assertJsonPath('data.attributes.measurements.0.type', ['value' => MeasurementType::Height->value, 'label' => 'total height/length'])
        ->assertJsonPath('data.attributes.measurements.0.value', 73.7)
        ->assertJsonPath('data.attributes.measurements.0.unit', ['value' => MeasurementUnit::Cm->value, 'label' => 'cm'])
        ->assertJsonPath('data.attributes.measurements.1.type', ['value' => MeasurementType::Width->value, 'label' => 'width'])
        ->assertJsonPath('data.attributes.measurements.1.value', 92.1)
        ->assertJsonPath('data.attributes.measurements.1.unit', ['value' => MeasurementUnit::Cm->value, 'label' => 'cm'])
        ->assertJsonPath('data.attributes.thumbnail.file_name', 'starry-night.jpg')
        ->assertJsonCount(1, 'data.attributes.authors')
        ->assertJsonPath('data.attributes.authors.0.label', 'Vincent van Gogh')
        ->assertJsonPath('data.attributes.authors.0.person.id', $authorPerson->id)
        ->assertJsonPath('data.attributes.authors.0.person.display_name', 'van Gogh, Vincent')
        ->assertJsonMissingPath('data.relationships.authors')
        ->assertJsonCount(1, 'data.relationships.collections.data')
        ->assertJsonCount(1, 'included')
        ->assertJsonPath('included.0.type', 'collections')
        ->assertJsonPath('included.0.id', (string) $collection->id)
        ->assertJsonPath('included.0.attributes.title', 'Post-Impressionism Masterpieces')
        ->assertJsonCount(1, 'included.0.attributes.images')
        ->assertJsonPath('included.0.attributes.images.0.file_name', 'starry-night.jpg');
});

it('returns 404 when artwork does not exist', function () {
    $response = getJson(route('artworks.show', ['artwork' => 'non-existent-artwork']));

    $response->assertNotFound();
});

it('returns localized attributes based on Accept-Language header', function () {
    Artwork::factory()->create([
        'slug' => 'czech-artwork',
        'title' => ['en' => 'English Title', 'cs' => 'Český název'],
        'description' => ['en' => 'English Description', 'cs' => 'Český popis'],
        'dating' => ['en' => 'English Dating', 'cs' => 'Česká datace'],
        'work_types' => [WorkType::Painting],
        'acquisition_method' => AcquisitionMethod::Donation,
    ]);

    $response = withHeader('Accept-Language', 'cs')
        ->getJson(route('artworks.show', ['artwork' => 'czech-artwork']));

    $response->assertOk()
        ->assertJsonPath('data.attributes.title', 'Český název')
        ->assertJsonPath('data.attributes.description', 'Český popis')
        ->assertJsonPath('data.attributes.dating', 'Česká datace')
        ->assertJsonPath('data.attributes.work_types.0', [['value' => 'painting', 'label' => 'malba']])
        ->assertJsonPath('data.attributes.acquisition_method', ['value' => 'donation', 'label' => 'dar']);
});

it('includes attached media in response with conversion dimensions', function () {
    Storage::fake('local');
    config()->set('media-library.queue_conversions_by_default', false);

    $artwork = Artwork::factory()->create([
        'slug' => 'artwork-with-image',
    ]);

    $file = UploadedFile::fake()->image('painting.jpg', 1200, 800);
    $media = $artwork->addMedia($file)->toMediaCollection('images', 'local');

    expect($media->fresh()->getCustomProperty('conversions.thumb.width'))->toBe(800)
        ->and($media->fresh()->getCustomProperty('conversions.thumb.height'))->toBe(533);

    $response = getJson(route('artworks.show', ['artwork' => 'artwork-with-image', 'include' => 'media']));

    $response->assertOk()
        ->assertJsonPath('data.attributes.thumbnail.file_name', 'painting.jpg')
        ->assertJsonPath('data.attributes.thumbnail.conversions.thumb.width', 800)
        ->assertJsonPath('data.attributes.thumbnail.conversions.thumb.height', 533)
        ->assertJsonCount(1, 'data.relationships.media.data')
        ->assertJsonPath('included.0.type', 'media')
        ->assertJsonPath('included.0.attributes.file_name', 'painting.jpg')
        ->assertJsonPath('included.0.attributes.conversions.thumb.width', 800)
        ->assertJsonPath('included.0.attributes.conversions.thumb.height', 533)
        ->assertJsonPath('included.0.attributes.conversions.thumb.url', fn (string $url) => $url !== '');
});

it('falls back to regular URLs when media disk does not support temporary URLs', function () {
    $tempRoot = \sys_get_temp_dir().'/art-public-media-test-'.\uniqid('', true);
    \mkdir($tempRoot, 0777, true);

    Storage::set('public', Storage::build([
        'driver' => 'local',
        'root' => $tempRoot,
        'url' => 'http://localhost/storage',
        'visibility' => 'public',
    ]));

    try {
        $artwork = Artwork::factory()->create([
            'slug' => 'artwork-with-public-image',
        ]);

        $file = UploadedFile::fake()->image('public-painting.jpg', 1000, 1000);
        $artwork->addMedia($file)->toMediaCollection('images', 'public');

        $response = getJson(route('artworks.show', ['artwork' => 'artwork-with-public-image', 'include' => 'media']));

        $response->assertOk()
            ->assertJsonCount(1, 'data.relationships.media.data')
            ->assertJsonPath('included.0.type', 'media')
            ->assertJsonPath('included.0.attributes.file_name', 'public-painting.jpg')
            ->assertJsonPath('included.0.attributes.url', fn (string $url) => \str_ends_with($url, '/public-painting.jpg'));
    } finally {
        File::deleteDirectory($tempRoot);
    }
});

it('returns localized measurement_note based on Accept-Language header', function () {
    Artwork::factory()->create([
        'slug' => 'various-dimensions',
        'measurement_note' => [
            'en' => 'various dimensions',
            'cs' => 'různé rozměry',
        ],
    ]);

    withHeader('Accept-Language', 'cs')
        ->getJson(route('artworks.show', ['artwork' => 'various-dimensions']))
        ->assertOk()
        ->assertJsonPath('data.attributes.measurement_note', 'různé rozměry');

    withHeader('Accept-Language', 'en')
        ->getJson(route('artworks.show', ['artwork' => 'various-dimensions']))
        ->assertOk()
        ->assertJsonPath('data.attributes.measurement_note', 'various dimensions');
});
