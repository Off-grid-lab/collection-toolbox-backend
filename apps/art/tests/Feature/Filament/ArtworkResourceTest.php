<?php

use Filament\Actions\DeleteAction;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Livewire\Livewire;
use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Filament\Resources\Artworks\Pages\CreateArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\EditArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\ListArtworks;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\Collection;
use Metafori\Core\Database\Seeders\RoleSeeder;
use Metafori\Core\Enums\DatePrecision;
use Metafori\Core\Models\Person;
use Metafori\Core\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RoleSeeder::class);
    actingAs(User::factory()->admin()->create());
});

it('can list artworks and filter by collection and acquisition method', function () {
    $collection = Collection::factory()->create();
    $matching = Artwork::factory()->create([
        'acquisition_method' => AcquisitionMethod::Donation,
    ]);
    $matching->collections()->attach($collection);

    $other = Artwork::factory()->create([
        'acquisition_method' => null,
    ]);

    Livewire::test(ListArtworks::class)
        ->assertCanSeeTableRecords([$matching, $other])
        ->filterTable('collections', $collection->id)
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other])
        ->resetTableFilters()
        ->filterTable('acquisition_method', AcquisitionMethod::Donation->value)
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other]);
});

it('can create an artwork', function () {
    $collection = Collection::factory()->create();

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART-0001',
            'slug' => 'art-0001',
            'title' => [
                'en' => 'Starry Night',
                'cs' => 'Hvězdná noc',
            ],
            'description' => [
                'en' => 'Oil on canvas painting.',
                'cs' => 'Olejomalba na plátně.',
            ],
            'dating' => [
                'en' => 'circa 1889',
                'cs' => 'kolem 1889',
            ],
            'creation_date' => [
                'is_range' => false,
                'precision' => DatePrecision::Year->value,
                'start' => '1889',
            ],
            'work_types' => [WorkType::Painting->value],
            'object_types' => [ObjectType::Positive->value],
            'mediums' => [Medium::Canvas->value],
            'techniques' => [Technique::Oil->value],
            'measurements' => [
                [
                    'type' => MeasurementType::Height->value,
                    'value' => 73.7,
                    'unit' => MeasurementUnit::Cm->value,
                ],
                [
                    'type' => MeasurementType::Width->value,
                    'value' => 92.1,
                    'unit' => MeasurementUnit::Cm->value,
                ],
            ],
            'measurement_note' => [
                'en' => 'various dimensions',
                'cs' => 'různé rozměry',
            ],
            'acquisition_method' => AcquisitionMethod::Donation->value,
            'acquisition_date' => [
                'is_range' => false,
                'precision' => DatePrecision::Year->value,
                'start' => '1941',
            ],
            'collections' => [$collection->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $artwork = Artwork::where('slug', 'art-0001')->first();

    expect($artwork)->not->toBeNull()
        ->and($artwork->identifier)->toBe('ART-0001')
        ->and($artwork->getTranslations('title'))->toBe([
            'en' => 'Starry Night',
            'cs' => 'Hvězdná noc',
        ])
        ->and($artwork->getTranslations('description'))->toBe([
            'en' => 'Oil on canvas painting.',
            'cs' => 'Olejomalba na plátně.',
        ])
        ->and($artwork->getTranslations('dating'))->toBe([
            'en' => 'circa 1889',
            'cs' => 'kolem 1889',
        ])
        ->and($artwork->creation_date?->start?->year)->toBe(1889)
        ->and($artwork->acquisition_date?->start?->year)->toBe(1941)
        ->and($artwork->acquisition_method)->toBe(AcquisitionMethod::Donation)
        ->and($artwork->work_types->pluck('value')->all())->toBe([WorkType::Painting->value])
        ->and($artwork->object_types->pluck('value')->all())->toBe([ObjectType::Positive->value])
        ->and($artwork->mediums->pluck('value')->all())->toBe([Medium::Canvas->value])
        ->and($artwork->techniques->pluck('value')->all())->toBe([Technique::Oil->value])
        ->and($artwork->measurements)->toHaveCount(2)
        ->and($artwork->measurements->first()->type)->toBe(MeasurementType::Height)
        ->and($artwork->measurements->first()->value)->toBe(73.7)
        ->and($artwork->getTranslations('measurement_note'))->toBe([
            'en' => 'various dimensions',
            'cs' => 'různé rozměry',
        ])
        ->and($artwork->collections->pluck('id')->all())->toBe([$collection->id]);
});

it('validates required and unique fields when creating an artwork', function () {
    Artwork::factory()->create(['slug' => 'existing-slug']);

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'slug' => '',
            'title' => ['en' => ''],
        ])
        ->call('create')
        ->assertHasFormErrors([
            'slug' => 'required',
            'title.en' => 'required',
        ]);

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'slug' => 'existing-slug',
            'title' => ['en' => 'Duplicate'],
        ])
        ->call('create')
        ->assertHasFormErrors([
            'slug' => 'unique',
        ]);
});

it('can edit an artwork including authors and delete it', function () {
    $artwork = Artwork::factory()->create([
        'slug' => 'original-slug',
    ]);
    $person = Person::factory()->create();

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->fillForm([
            'identifier' => 'ART-9999',
            'title' => [
                'en' => 'Updated Title',
                'cs' => 'Aktualizovaný název',
            ],
            'authors' => [
                [
                    'person_id' => $person->id,
                    'label' => null,
                ],
                [
                    'person_id' => null,
                    'label' => 'Unknown Artist',
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $artwork->refresh();

    expect($artwork->identifier)->toBe('ART-9999')
        ->and($artwork->getTranslations('title'))->toEqual([
            'en' => 'Updated Title',
            'cs' => 'Aktualizovaný název',
        ])
        ->and($artwork->authors)->toHaveCount(2)
        ->and($artwork->authors[0]->person_id)->toBe($person->id)
        ->and($artwork->authors[1]->label)->toBe('Unknown Artist');

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->callAction(DeleteAction::class);

    assertModelMissing($artwork);
});

it('reindexes the artwork with its collections after creation', function () {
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

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'slug' => 'indexed-artwork',
            'title' => ['en' => 'Indexed Artwork'],
            'collections' => [$collection->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $artwork = Artwork::where('slug', 'indexed-artwork')->firstOrFail();

    expect($indexed[$artwork->id]['collection']['id'] ?? null)->toBe([$collection->id]);
});

it('persists cleared values when switching existing author rows between person and label', function () {
    $artwork = Artwork::factory()->create();
    $person1 = Person::factory()->create();
    $person2 = Person::factory()->create();

    $personAuthor = ArtworkAuthor::factory()->for($artwork)->for($person1)->create([
        'label' => null,
        'sort_order' => 1,
    ]);
    $labelAuthor = ArtworkAuthor::factory()->for($artwork)->create([
        'person_id' => null,
        'label' => 'Anonymous',
        'sort_order' => 2,
    ]);

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->fillForm([
            'authors' => [
                "record-{$personAuthor->id}" => [
                    'person_id' => null,
                    'label' => 'Workshop of Master',
                ],
                "record-{$labelAuthor->id}" => [
                    'person_id' => $person2->id,
                    'label' => null,
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $personAuthor->refresh();
    $labelAuthor->refresh();

    expect($personAuthor->person_id)->toBeNull()
        ->and($personAuthor->label)->toBe('Workshop of Master')
        ->and($labelAuthor->person_id)->toBe($person2->id)
        ->and($labelAuthor->label)->toBeNull();
});

it('sorts artworks by translated title using the current locale with fallback', function () {
    app()->setLocale('cs');
    config(['app.fallback_locale' => 'en']);

    $zulu = Artwork::factory()->create([
        'title' => ['cs' => 'Zulu'],
    ]);
    $alpha = Artwork::factory()->create([
        'title' => ['cs' => 'Alpha', 'en' => 'Alpha EN'],
    ]);
    $middleFallback = Artwork::factory()->create([
        'title' => ['en' => 'Middle'],
    ]);

    Livewire::test(ListArtworks::class)
        ->sortTable('title', 'asc')
        ->assertCanSeeTableRecords([$alpha, $middleFallback, $zulu], inOrder: true)
        ->sortTable('title', 'desc')
        ->assertCanSeeTableRecords([$zulu, $middleFallback, $alpha], inOrder: true);
});
