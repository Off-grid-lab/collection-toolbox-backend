<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;
use Metafori\Art\Models\CollectionCategory;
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

it('limits preview artworks to 8 for featured and 1 for non-featured collections in collection order', function () {
    Storage::fake('local');
    $restCollection = Collection::factory()->create(['title' => ['en' => 'Alpha'], 'is_featured' => false]);
    $featuredCollection = Collection::factory()->featured()->create(['title' => ['en' => 'Zeta']]);

    $artworks = Artwork::factory()->count(9)->create()->values();
    $artworks->each(function (Artwork $artwork, int $index) {
        $artwork->addMedia(UploadedFile::fake()->image("image-{$index}.jpg"))->toMediaCollection('images', 'local');
    });
    $withoutImage = Artwork::factory()->create();

    $featuredCollection->artworks()->attach($withoutImage, ['sort_order' => 0]);
    $artworks->each(function (Artwork $artwork, int $index) use ($featuredCollection) {
        $featuredCollection->artworks()->attach($artwork, ['sort_order' => 9 - $index]);
    });

    $restCollection->artworks()->attach($withoutImage, ['sort_order' => 0]);
    $restCollection->artworks()->attach($artworks[0], ['sort_order' => 2]);
    $restCollection->artworks()->attach($artworks[1], ['sort_order' => 1]);

    $expectedFeaturedIds = $artworks->reverse()->take(8)->pluck('id')->map(\strval(...))->values()->all();

    $featuredResponse = getJson(route('collections.featured', ['include' => 'previewArtworks']))->assertSuccessful();
    $restResponse = getJson(route('collections.index', ['sort' => 'title', 'include' => 'previewArtworks']))->assertSuccessful();

    expect($featuredResponse->json('data.0.id'))->toBe((string) $featuredCollection->id)
        ->and($restResponse->json('data.0.id'))->toBe((string) $restCollection->id)
        ->and(collect($featuredResponse->json('data.0.relationships.previewArtworks.data'))->pluck('id')->all())->toBe($expectedFeaturedIds)
        ->and(collect($restResponse->json('data.0.relationships.previewArtworks.data'))->pluck('id')->all())->toBe([(string) $artworks[1]->id]);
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
        ->assertJsonPath('data.attributes.datespan', ['is_range' => false, 'date' => '1920-01-01', 'precision' => 'year']);

    getJson(route('collections.show', $empty))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', null);

    getJson(route('collections.show', $openEnded))
        ->assertSuccessful()
        ->assertJsonPath('data.attributes.datespan', ['is_range' => false, 'date' => '1950-01-01', 'precision' => 'year']);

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

it('excludes unpublished collections from index, featured, and show while indexing all collections on artworks', function () {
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
    getJson(route('collections.show', 99999))->assertNotFound();

    expect($artwork->fresh()->toSearchableArray()['collection']['id'])
        ->toEqualCanonicalizing([$published->id, $draft->id, $scheduled->id]);
});
