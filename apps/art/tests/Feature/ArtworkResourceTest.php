<?php

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\MeasurementUnit;
use Metafori\Art\Filament\Resources\Artworks\Pages\CreateArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\EditArtwork;
use Metafori\Art\Filament\Resources\Artworks\Pages\ListArtworks;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;
use Metafori\Core\Data\FuzzyDate;
use Metafori\Core\Enums\DatePrecision;
use Metafori\Core\Enums\Role as RoleEnum;
use Metafori\Core\Models\User;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('app.locale', 'cs');
    Role::create(['name' => RoleEnum::Admin->value]);
    actingAs(User::factory()->admin()->create());
});

test('edit page renders an imported artwork with a selected translated collection', function () {
    $artwork = Artwork::factory()->create([
        'title' => ['cs' => 'Lidice'],
        'measurements' => [
            ['type' => MeasurementType::Height->value, 'value' => 13.0, 'unit' => MeasurementUnit::Cm->value],
            ['type' => MeasurementType::Width->value, 'value' => 18.0, 'unit' => MeasurementUnit::Cm->value],
        ],
    ]);
    $artwork->authors()->create(['label' => 'autor neznámý']);
    $collection = Collection::factory()->create([
        'title' => ['cs' => 'Fotografie, filmy, videozáznamy a jiná média'],
    ]);
    $artwork->collections()->attach($collection, ['sort_order' => 0]);

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('Fotografie, filmy, videozáznamy a jiná média');
});

test('administrator can delete an artwork from edit page', function () {
    $artwork = Artwork::factory()->create([
        'title' => ['cs' => 'Artwork to delete'],
    ]);

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertHasNoErrors();

    expect(Artwork::find($artwork->id))->toBeNull();
});

test('administrator can delete an artwork from list page table action', function () {
    $artwork = Artwork::factory()->create([
        'title' => ['cs' => 'Artwork to delete in table'],
    ]);

    Livewire::test(ListArtworks::class)
        ->callAction(TestAction::make('delete')->table($artwork))
        ->assertHasNoErrors();

    expect(Artwork::find($artwork->id))->toBeNull();
});

test('administrator can create an artwork with slug', function () {
    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/01',
            'slug' => 'art-2026-01',
            'title' => ['en' => 'Artwork 01'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $artwork = Artwork::where('identifier', 'ART/2026/01')->first();
    expect($artwork)->not->toBeNull()
        ->and($artwork->slug)->toBe('art-2026-01');
});

test('artwork slug is required and unique in admin form', function () {
    Artwork::factory()->create(['slug' => 'existing-slug']);

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/01',
            'slug' => '',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'required']);

    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/01',
            'slug' => 'existing-slug',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique']);
});

test('administrator can create an artwork with fuzzy creation date', function () {
    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/02',
            'slug' => 'art-2026-02',
            'title' => ['en' => 'Artwork 02'],
            'creation_date' => [
                'precision' => 'year',
                'is_range' => false,
                'start' => '1995',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $artwork = Artwork::where('identifier', 'ART/2026/02')->first();
    expect($artwork)->not->toBeNull()
        ->and($artwork->creation_date)->not->toBeNull()
        ->and($artwork->creation_date->startPrecision->value)->toBe('year')
        ->and($artwork->creation_date->start->format('Y'))->toBe('1995');
});

test('administrator can create an artwork with fuzzy range creation date with independent precisions', function () {
    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/03',
            'slug' => 'art-2026-03',
            'title' => ['en' => 'Artwork 03'],
            'creation_date' => [
                'is_range' => true,
                'start_precision' => 'year',
                'end_precision' => 'month',
                'start' => '1990',
                'end' => '1995-06',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $artwork = Artwork::where('identifier', 'ART/2026/03')->first();
    expect($artwork)->not->toBeNull()
        ->and($artwork->creation_date)->not->toBeNull()
        ->and($artwork->creation_date->isRange)->toBeTrue()
        ->and($artwork->creation_date->startPrecision->value)->toBe('year')
        ->and($artwork->creation_date->endPrecision->value)->toBe('month')
        ->and($artwork->creation_date->start->format('Y'))->toBe('1990')
        ->and($artwork->creation_date->end->format('Y-m'))->toBe('1995-06');
});

test('administrator can edit an artwork with fuzzy range creation date with independent precisions', function () {
    $artwork = Artwork::factory()->create([
        'creation_date' => FuzzyDate::single('1990-01-01', DatePrecision::Year),
    ]);

    Livewire::test(EditArtwork::class, ['record' => $artwork->getRouteKey()])
        ->fillForm([
            'creation_date' => [
                'is_range' => true,
                'start_precision' => 'year',
                'end_precision' => 'day',
                'start' => '1990',
                'end' => '1998-05-12',
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $freshArtwork = $artwork->fresh();
    expect($freshArtwork->creation_date)->not->toBeNull()
        ->and($freshArtwork->creation_date->isRange)->toBeTrue()
        ->and($freshArtwork->creation_date->startPrecision->value)->toBe('year')
        ->and($freshArtwork->creation_date->endPrecision->value)->toBe('day')
        ->and($freshArtwork->creation_date->start->format('Y'))->toBe('1990')
        ->and($freshArtwork->creation_date->end->format('Y-m-d'))->toBe('1998-05-12');
});

test('administrator can create an artwork with textual dating and fuzzy creation date in dating section', function () {
    Livewire::test(CreateArtwork::class)
        ->fillForm([
            'identifier' => 'ART/2026/04',
            'slug' => 'art-2026-04',
            'title' => ['en' => 'Artwork 04'],
            'dating' => [
                'cs' => 'kolem roku 1920',
            ],
            'creation_date' => [
                'precision' => 'year',
                'is_range' => false,
                'start' => '1920',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $artwork = Artwork::where('identifier', 'ART/2026/04')->first();
    expect($artwork)->not->toBeNull()
        ->and($artwork->getTranslation('dating', 'cs'))->toBe('kolem roku 1920')
        ->and($artwork->creation_date)->not->toBeNull()
        ->and($artwork->creation_date->startPrecision->value)->toBe('year')
        ->and($artwork->creation_date->start->format('Y'))->toBe('1920');
});
