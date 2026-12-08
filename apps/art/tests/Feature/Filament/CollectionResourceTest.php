<?php

use Filament\Actions\AttachAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DetachAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
