<?php

use Filament\Actions\AttachAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Livewire\Livewire;
use Metafori\Art\Filament\Resources\Collections\Pages\CreateCollection;
use Metafori\Art\Filament\Resources\Collections\Pages\EditCollection;
use Metafori\Art\Filament\Resources\Collections\Pages\ListCollections;
use Metafori\Art\Filament\Resources\Collections\RelationManagers\ArtworksRelationManager;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;
use Metafori\Art\Models\CollectionCategory;
use Metafori\Core\Database\Seeders\RoleSeeder;
use Metafori\Core\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RoleSeeder::class);
    actingAs(User::factory()->admin()->create());
});

it('can list collections and filter by category, featured, and published status', function () {
    $category = CollectionCategory::factory()->create();
    $featuredPublished = Collection::factory()->featured()->create([
        'collection_category_id' => $category->id,
        'published_at' => now()->subDay(),
    ]);
    $unpublished = Collection::factory()->unpublished()->create([
        'is_featured' => false,
    ]);

    Livewire::test(ListCollections::class)
        ->assertCanSeeTableRecords([$featuredPublished, $unpublished])
        ->filterTable('collection_category_id', $category->id)
        ->assertCanSeeTableRecords([$featuredPublished])
        ->assertCanNotSeeTableRecords([$unpublished])
        ->resetTableFilters()
        ->filterTable('is_featured', true)
        ->assertCanSeeTableRecords([$featuredPublished])
        ->assertCanNotSeeTableRecords([$unpublished])
        ->resetTableFilters()
        ->filterTable('published', false)
        ->assertCanSeeTableRecords([$unpublished])
        ->assertCanNotSeeTableRecords([$featuredPublished]);
});

it('can create a collection', function () {
    $category = CollectionCategory::factory()->create();

    Livewire::test(CreateCollection::class)
        ->fillForm([
            'collection_category_id' => $category->id,
            'title' => [
                'en' => 'Modern Art',
                'cs' => 'Moderní umění',
            ],
            'summary' => [
                'en' => 'Short summary',
                'cs' => 'Krátké shrnutí',
            ],
            'description' => [
                'en' => 'Full description',
                'cs' => 'Celý popis',
            ],
            'author' => [
                'en' => 'Curator Name',
                'cs' => 'Jméno kurátora',
            ],
            'published_at' => '2026-11-17 12:30:00',
            'is_featured' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $collection = Collection::first();

    expect($collection)->not->toBeNull()
        ->and($collection->collection_category_id)->toBe($category->id)
        ->and($collection->getTranslations('title'))->toBe([
            'en' => 'Modern Art',
            'cs' => 'Moderní umění',
        ])
        ->and($collection->getTranslations('summary'))->toBe([
            'en' => 'Short summary',
            'cs' => 'Krátké shrnutí',
        ])
        ->and($collection->getTranslations('description'))->toBe([
            'en' => 'Full description',
            'cs' => 'Celý popis',
        ])
        ->and($collection->getTranslations('author'))->toBe([
            'en' => 'Curator Name',
            'cs' => 'Jméno kurátora',
        ])
        ->and($collection->is_featured)->toBeTrue()
        ->and($collection->published_at?->format('Y-m-d H:i:s'))->toBe('2026-11-17 12:30:00');
});

it('validates required title in fallback locale when creating a collection', function () {
    Livewire::test(CreateCollection::class)
        ->fillForm([
            'title' => ['en' => ''],
        ])
        ->call('create')
        ->assertHasFormErrors([
            'title.en' => 'required',
        ]);
});

it('can edit and delete a collection', function () {
    $collection = Collection::factory()->create([
        'is_featured' => false,
    ]);

    Livewire::test(EditCollection::class, ['record' => $collection->getRouteKey()])
        ->fillForm([
            'title' => [
                'en' => 'Updated Collection',
                'cs' => 'Aktualizovaná kolekce',
            ],
            'is_featured' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $collection->refresh();

    expect($collection->getTranslations('title'))->toEqual([
        'en' => 'Updated Collection',
        'cs' => 'Aktualizovaná kolekce',
    ])->and($collection->is_featured)->toBeTrue();

    Livewire::test(EditCollection::class, ['record' => $collection->getRouteKey()])
        ->callAction(DeleteAction::class);

    assertModelMissing($collection);
});

it('can attach and detach artworks via the relation manager', function () {
    $collection = Collection::factory()->create();
    $artwork = Artwork::factory()->create();

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->callTableAction(AttachAction::class, data: [
            'recordId' => $artwork->id,
        ])
        ->assertHasNoTableActionErrors()
        ->assertCanSeeTableRecords([$artwork]);

    expect($collection->fresh()->artworks->pluck('id')->all())->toBe([$artwork->id]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->callTableAction(DetachAction::class, $artwork)
        ->assertCanNotSeeTableRecords([$artwork]);

    expect($collection->fresh()->artworks)->toBeEmpty();
});

it('can reorder artworks on the pivot table via the relation manager', function () {
    $collection = Collection::factory()->create();
    $first = Artwork::factory()->create();
    $second = Artwork::factory()->create();

    $collection->artworks()->attach($first->id, ['sort_order' => 1]);
    $collection->artworks()->attach($second->id, ['sort_order' => 2]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->call('reorderTable', [(string) $second->id, (string) $first->id]);

    expect($collection->artworks()->orderByPivot('sort_order')->pluck('artworks.id')->all())->toBe([$second->id, $first->id]);
});

it('synchronizes artwork search index when attaching, detaching, or bulk-detaching in the relation manager', function () {
    $indexed = [];
    $engine = new class($indexed) extends NullEngine
    {
        /** @param array<int, array<string, mixed>> $indexed */
        public function __construct(public array &$indexed) {}

        /** @param EloquentCollection<int, Artwork> $models */
        public function update($models): void
        {
            foreach ($models as $model) {
                $this->indexed[$model->getKey()] = $model->toSearchableArray();
            }
        }
    };

    app(EngineManager::class)->extend('recording', fn () => $engine);
    config(['scout.driver' => 'recording', 'scout.queue' => false]);

    $collection = Collection::factory()->create();
    $artwork1 = Artwork::factory()->create();
    $artwork2 = Artwork::factory()->create();

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->callTableAction(AttachAction::class, data: ['recordId' => $artwork1->id])
        ->callTableAction(AttachAction::class, data: ['recordId' => $artwork2->id]);

    expect($indexed[$artwork1->id]['collection']['id'] ?? null)->toBe([$collection->id])
        ->and($indexed[$artwork2->id]['collection']['id'] ?? null)->toBe([$collection->id]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->callTableAction(DetachAction::class, $artwork1);

    expect($indexed[$artwork1->id]['collection']['id'] ?? null)->toBe([]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->callTableBulkAction(DetachBulkAction::class, [$artwork2]);

    expect($indexed[$artwork2->id]['collection']['id'] ?? null)->toBe([]);
});

it('reindexes affected artworks when collections are deleted via row, bulk, or edit actions', function () {
    $indexed = [];
    $engine = new class($indexed) extends NullEngine
    {
        /** @param array<int, array<string, mixed>> $indexed */
        public function __construct(public array &$indexed) {}

        /** @param EloquentCollection<int, Artwork> $models */
        public function update($models): void
        {
            foreach ($models as $model) {
                $this->indexed[$model->getKey()] = $model->toSearchableArray();
            }
        }
    };

    app(EngineManager::class)->extend('recording', fn () => $engine);
    config(['scout.driver' => 'recording', 'scout.queue' => false]);

    $rowCollection = Collection::factory()->create();
    $bulkCollection = Collection::factory()->create();
    $editCollection = Collection::factory()->create();

    $rowArtwork = Artwork::factory()->create();
    $bulkArtwork = Artwork::factory()->create();
    $editArtwork = Artwork::factory()->create();

    $rowCollection->artworks()->attach($rowArtwork);
    $bulkCollection->artworks()->attach($bulkArtwork);
    $editCollection->artworks()->attach($editArtwork);

    expect($indexed[$rowArtwork->id]['collection']['id'] ?? null)->toBe([$rowCollection->id])
        ->and($indexed[$bulkArtwork->id]['collection']['id'] ?? null)->toBe([$bulkCollection->id])
        ->and($indexed[$editArtwork->id]['collection']['id'] ?? null)->toBe([$editCollection->id]);

    Livewire::test(ListCollections::class)
        ->callTableAction(DeleteAction::class, $rowCollection)
        ->callTableBulkAction(DeleteBulkAction::class, [$bulkCollection]);

    Livewire::test(EditCollection::class, ['record' => $editCollection->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect($indexed[$rowArtwork->id]['collection']['id'] ?? null)->toBe([])
        ->and($indexed[$bulkArtwork->id]['collection']['id'] ?? null)->toBe([])
        ->and($indexed[$editArtwork->id]['collection']['id'] ?? null)->toBe([]);
});

it('sorts collections by translated title and category title using the current locale with fallback', function () {
    app()->setLocale('cs');
    config(['app.fallback_locale' => 'en']);

    $categoryZulu = CollectionCategory::factory()->create([
        'title' => ['cs' => 'Zulu Cat'],
    ]);
    $categoryAlpha = CollectionCategory::factory()->create([
        'title' => ['cs' => 'Alpha Cat', 'en' => 'Alpha Cat EN'],
    ]);
    $categoryMiddle = CollectionCategory::factory()->create([
        'title' => ['en' => 'Middle Cat'],
    ]);

    $zulu = Collection::factory()->create([
        'collection_category_id' => $categoryAlpha->id,
        'title' => ['cs' => 'Zulu'],
    ]);
    $alpha = Collection::factory()->create([
        'collection_category_id' => $categoryZulu->id,
        'title' => ['cs' => 'Alpha', 'en' => 'Alpha EN'],
    ]);
    $middle = Collection::factory()->create([
        'collection_category_id' => $categoryMiddle->id,
        'title' => ['en' => 'Middle'],
    ]);

    Livewire::test(ListCollections::class)
        ->sortTable('title', 'asc')
        ->assertCanSeeTableRecords([$alpha, $middle, $zulu], inOrder: true)
        ->sortTable('title', 'desc')
        ->assertCanSeeTableRecords([$zulu, $middle, $alpha], inOrder: true)
        ->sortTable('category.title', 'asc')
        ->assertCanSeeTableRecords([$zulu, $middle, $alpha], inOrder: true)
        ->sortTable('category.title', 'desc')
        ->assertCanSeeTableRecords([$alpha, $middle, $zulu], inOrder: true);
});

it('sorts artworks in the relation manager by title and identifier over pivot sort_order', function () {
    app()->setLocale('cs');
    config(['app.fallback_locale' => 'en']);

    $collection = Collection::factory()->create();
    $zulu = Artwork::factory()->create([
        'identifier' => 'ART-002',
        'title' => ['cs' => 'Zulu'],
    ]);
    $alpha = Artwork::factory()->create([
        'identifier' => 'ART-001',
        'title' => ['cs' => 'Alpha', 'en' => 'Alpha EN'],
    ]);

    $collection->artworks()->attach($zulu->id, ['sort_order' => 1]);
    $collection->artworks()->attach($alpha->id, ['sort_order' => 2]);

    Livewire::test(ArtworksRelationManager::class, [
        'ownerRecord' => $collection,
        'pageClass' => EditCollection::class,
    ])
        ->assertCanSeeTableRecords([$zulu, $alpha], inOrder: true)
        ->sortTable('title', 'asc')
        ->assertCanSeeTableRecords([$alpha, $zulu], inOrder: true)
        ->sortTable('title', 'desc')
        ->assertCanSeeTableRecords([$zulu, $alpha], inOrder: true)
        ->sortTable('identifier', 'asc')
        ->assertCanSeeTableRecords([$alpha, $zulu], inOrder: true);
});
