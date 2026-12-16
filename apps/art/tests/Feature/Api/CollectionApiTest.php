<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\Collection;
use Metafori\Art\Models\CollectionCategory;
use Metafori\Art\Repositories\ArtworkRepository;
use Metafori\Core\Data\FuzzyDate;
use Metafori\Core\Enums\DatePrecision;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

it('paginates and sorts collections with translated details and artwork counts', function () {
    $first = Collection::factory()->create(['title' => ['en' => 'Alpha'], 'description' => ['en' => 'Description'], 'is_featured' => false, 'published_at' => '2026-11-17 12:30:00']);
    Collection::factory()->create(['title' => ['en' => 'Beta']]);
    $first->artworks()->attach(Artwork::factory()->create());

    getJson(route('collections.index', ['sort' => 'title', 'per_page' => 1]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', (string) $first->id)
        ->assertJsonPath('data.0.attributes.title', 'Alpha')
        ->assertJsonPath('data.0.attributes.description', 'Description')
        ->assertJsonPath('data.0.attributes.published_at', '2026-11-17T12:30:00.000000Z')
        ->assertJsonPath('data.0.attributes.is_featured', false)
        ->assertJsonPath('data.0.attributes.artworks_count', 1);

    getJson(route('collections.index', ['sort' => 'invalid']))->assertUnprocessable();
});

it('lists all featured collections unpaginated ordered by published_at desc and paginates non-featured collections on index', function () {
    $olderFeatured = Collection::factory()->featured()->create(['published_at' => now()->subDays(2)]);
    $newerFeatured = Collection::factory()->featured()->create(['published_at' => now()->subDay()]);
    $other = Collection::factory()->count(3)->create(['is_featured' => false]);

    getJson(route('collections.featured'))
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', (string) $newerFeatured->id)
        ->assertJsonPath('data.1.id', (string) $olderFeatured->id)
        ->assertJsonMissingPath('meta.total');

    getJson(route('collections.index', ['per_page' => 1, 'page' => 1]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $other[0]->id)
        ->assertJsonPath('meta.total', 3);

    getJson(route('collections.index', ['per_page' => 1, 'page' => 2]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $other[1]->id)
        ->assertJsonPath('meta.total', 3);
});

it('shows a collection and paginates its indexed artworks', function () {
    $collection = Collection::factory()->create(['title' => ['en' => 'Collection'], 'published_at' => '2026-11-17 12:30:00']);
    $first = Artwork::factory()->create(['title' => ['en' => 'Alpha']]);
    $second = Artwork::factory()->create(['title' => ['en' => 'Beta']]);
    $collection->artworks()->attach($first, ['sort_order' => 2]);
    $collection->artworks()->attach($second, ['sort_order' => 1]);
    $calls = 0;
    $repository = Mockery::mock(ArtworkRepository::class);
    $repository->shouldReceive('paginate')
        ->withArgs(function ($filters, $sorts, $locale, $perPage) use ($collection) {
            return $filters === ['collection.id' => [$collection->id]]
                && \in_array($sorts, [[], ['title' => 'asc'], ['title' => 'desc']], true)
                && $locale === 'en' && $perPage === 1;
        })
        ->andReturnUsing(function ($filters, $sorts) use (&$calls, $first, $second) {
            $calls++;
            $artwork = $sorts === ['title' => 'asc'] ? $first : $second;

            return new LengthAwarePaginator(collect([$artwork]), 2, 1);
        });
    app()->instance(ArtworkRepository::class, $repository);

    getJson(route('collections.show', $collection))->assertSuccessful()
        ->assertJsonPath('data.attributes.published_at', '2026-11-17T12:30:00.000000Z')
        ->assertJsonPath('data.attributes.artworks_count', 2);
    getJson(route('collections.artworks', ['collection' => $collection, 'per_page' => 1]))
        ->assertSuccessful()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', (string) $second->id);
    getJson(route('collections.artworks', ['collection' => $collection, 'page' => 0]))
        ->assertUnprocessable()->assertJsonValidationErrors('page');
    getJson(route('collections.artworks', ['collection' => $collection, 'per_page' => 101]))
        ->assertUnprocessable()->assertJsonValidationErrors('per_page');
    getJson(route('collections.artworks', ['collection' => $collection, 'sort' => 'title', 'per_page' => 1]))
        ->assertSuccessful()->assertJsonPath('data.0.id', (string) $first->id);
    getJson(route('collections.artworks', ['collection' => $collection, 'sort' => '-title', 'per_page' => 1]))
        ->assertSuccessful()->assertJsonPath('data.0.id', (string) $second->id);
    getJson(route('collections.artworks', ['collection' => $collection, 'sort' => 'invalid']))
        ->assertUnprocessable()->assertJsonValidationErrors('sort');
    getJson(route('collections.show', 99999))->assertNotFound();
    getJson(route('collections.artworks', 99999))->assertNotFound();
    expect($calls)->toBe(3);
});

it('includes collection images and artwork authors and media', function () {
    Storage::fake('local');
    $collection = Collection::factory()->create();
    $artwork = Artwork::factory()->create();
    $collection->artworks()->attach($artwork);
    ArtworkAuthor::factory()->create(['artwork_id' => $artwork->id, 'label' => 'Artist']);
    $artwork->addMedia(UploadedFile::fake()->image('artwork.jpg'))->toMediaCollection('images', 'local');
    $artwork->addMedia(UploadedFile::fake()->image('artwork-second.jpg'))->toMediaCollection('images', 'local');
    $artwork->addMedia(UploadedFile::fake()->create('document.pdf'))->toMediaCollection('documents', 'local');
    $repository = Mockery::mock(ArtworkRepository::class);
    $repository->shouldReceive('paginate')
        ->withArgs(fn ($filters, $sorts, $locale, $perPage) => $filters === ['collection.id' => [$collection->id]]
            && $sorts === []
            && $locale === 'en'
            && $perPage === 15)
        ->andReturn(new LengthAwarePaginator(collect([$artwork->load('authors.person', 'media')]), 1, 15));
    app()->instance(ArtworkRepository::class, $repository);

    getJson(route('collections.index'))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.0.attributes.images')
        ->assertJsonPath('data.0.attributes.images.0.file_name', 'artwork.jpg');
    getJson(route('collections.artworks', ['collection' => $collection, 'include' => 'media']))
        ->assertSuccessful()
        ->assertJsonPath('data.0.attributes.authors.0.label', 'Artist')
        ->assertJsonPath('data.0.attributes.authors.0.person', null)
        ->assertJsonPath('data.0.attributes.thumbnail.file_name', 'artwork.jpg')
        ->assertJsonPath('included.0.attributes.file_name', 'artwork.jpg');
});

it('limits collection images to the first image of 8 artworks for featured and 1 artwork for non-featured in collection order', function () {
    Storage::fake('local');
    $restCollection = Collection::factory()->create(['title' => ['en' => 'Alpha'], 'is_featured' => false]);
    $featuredCollection = Collection::factory()->featured()->create(['title' => ['en' => 'Zeta']]);

    $artworks = Artwork::factory()->count(9)->create()->values();
    $firstImages = $artworks->map(function (Artwork $artwork, int $index) {
        $artwork->addMedia(UploadedFile::fake()->create("doc-{$index}.pdf"))->toMediaCollection('documents', 'local');
        $first = $artwork->addMedia(UploadedFile::fake()->image("image-{$index}-first.jpg"))->toMediaCollection('images', 'local');
        $artwork->addMedia(UploadedFile::fake()->image("image-{$index}-second.jpg"))->toMediaCollection('images', 'local');

        return $first;
    });
    $withoutImage = Artwork::factory()->create();

    $featuredCollection->artworks()->attach($withoutImage, ['sort_order' => 0]);
    $artworks->each(function (Artwork $artwork, int $index) use ($featuredCollection) {
        $featuredCollection->artworks()->attach($artwork, ['sort_order' => 9 - $index]);
    });

    $restCollection->artworks()->attach($withoutImage, ['sort_order' => 0]);
    $restCollection->artworks()->attach($artworks[0], ['sort_order' => 2]);
    $restCollection->artworks()->attach($artworks[1], ['sort_order' => 1]);

    $expectedFeaturedFileNames = $firstImages->reverse()->take(8)->pluck('file_name')->values()->all();

    $featuredResponse = getJson(route('collections.featured'))->assertSuccessful();
    $restResponse = getJson(route('collections.index', ['sort' => 'title']))->assertSuccessful();
    $showResponse = getJson(route('collections.show', $featuredCollection))->assertSuccessful();

    expect($featuredResponse->json('data.0.id'))->toBe((string) $featuredCollection->id)
        ->and($restResponse->json('data.0.id'))->toBe((string) $restCollection->id)
        ->and(collect($featuredResponse->json('data.0.attributes.images'))->pluck('file_name')->all())->toBe($expectedFeaturedFileNames)
        ->and(collect($restResponse->json('data.0.attributes.images'))->pluck('file_name')->all())->toBe([$firstImages[1]->file_name])
        ->and($showResponse->json('data.attributes'))->not->toHaveKey('images');
});

it('computes collection datespan from min and max artwork creation years', function () {
    $spanning = Collection::factory()->create(['title' => ['en' => 'Spanning']]);
    $spanning->artworks()->attach([
        Artwork::factory()->create(['creation_date' => FuzzyDate::range('1918-01-01', DatePrecision::Year, '1925-12-31', DatePrecision::Year)])->id,
        Artwork::factory()->create(['creation_date' => FuzzyDate::single('1980-06-01', DatePrecision::Year)])->id,
        Artwork::factory()->create(['creation_date' => null])->id,
    ]);

    $singleYear = Collection::factory()->create(['title' => ['en' => 'Single']]);
    $singleYear->artworks()->attach(
        Artwork::factory()->create(['creation_date' => FuzzyDate::single('1920-05-01', DatePrecision::Year)])->id
    );

    $empty = Collection::factory()->create(['title' => ['en' => 'Empty']]);
    $empty->artworks()->attach(
        Artwork::factory()->create(['creation_date' => null])->id
    );

    $openEnded = Collection::factory()->create(['title' => ['en' => 'Open']]);
    $openEnded->artworks()->attach(
        Artwork::factory()->create(['creation_date' => FuzzyDate::range('1950-01-01', DatePrecision::Year, null, DatePrecision::Year)])->id
    );

    getJson(route('collections.show', $spanning))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', ['is_range' => true, 'start' => ['date' => '1918-01-01', 'precision' => 'year'], 'end' => ['date' => '1980-01-01', 'precision' => 'year']]);

    getJson(route('collections.show', $singleYear))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', ['is_range' => false, 'start' => ['date' => '1920-01-01', 'precision' => 'year'], 'end' => ['date' => '1920-12-31', 'precision' => 'year']]);

    getJson(route('collections.show', $empty))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', null);

    getJson(route('collections.show', $openEnded))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', ['is_range' => false, 'start' => ['date' => '1950-01-01', 'precision' => 'year'], 'end' => ['date' => '1950-12-31', 'precision' => 'year']]);

    expect(Collection::query()->withDatespan()->findOrFail($spanning->id)->datespan->toArray())
        ->toBe(['is_range' => true, 'start' => ['date' => '1918-01-01', 'precision' => 'year'], 'end' => ['date' => '1980-01-01', 'precision' => 'year']])
        ->and(Collection::query()->withDatespan()->findOrFail($empty->id)->datespan)->toBeNull();
});

it('includes translated collection category relationship', function () {
    $category = CollectionCategory::factory()->create([
        'title' => ['en' => 'Exhibitions', 'cs' => 'Výstavy'],
    ]);
    $collection = Collection::factory()->create([
        'collection_category_id' => $category->id,
    ]);

    getJson(route('collections.index', ['include' => 'category']))
        ->assertSuccessful()
        ->assertJsonPath('data.0.relationships.category.data.id', (string) $category->id)
        ->assertJsonPath('included.0.type', 'collection_categories')
        ->assertJsonPath('included.0.attributes.title', 'Exhibitions');

    getJson(route('collections.show', ['collection' => $collection, 'include' => 'category']))
        ->assertSuccessful()
        ->assertJsonPath('data.relationships.category.data.id', (string) $category->id)
        ->assertJsonPath('included.0.type', 'collection_categories')
        ->assertJsonPath('included.0.attributes.title', 'Exhibitions');
});

it('excludes unpublished collections from index, show, and artworks while indexing all collections on artworks', function () {
    $published = Collection::factory()->create(['published_at' => now()->subDay()]);
    $draft = Collection::factory()->unpublished()->create();
    $scheduled = Collection::factory()->create(['published_at' => now()->addDay()]);

    $artwork = Artwork::factory()->create();
    $artwork->collections()->attach([$published->id, $draft->id, $scheduled->id]);

    getJson(route('collections.index'))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $published->id);

    getJson(route('collections.featured'))
        ->assertSuccessful()
        ->assertJsonCount(0, 'data');

    getJson(route('collections.show', $draft))->assertNotFound();
    getJson(route('collections.show', $scheduled))->assertNotFound();
    getJson(route('collections.artworks', $draft))->assertNotFound();
    getJson(route('collections.artworks', $scheduled))->assertNotFound();

    expect($artwork->fresh()->toSearchableArray()['collection']['id'])
        ->toEqualCanonicalizing([$published->id, $draft->id, $scheduled->id]);
});
