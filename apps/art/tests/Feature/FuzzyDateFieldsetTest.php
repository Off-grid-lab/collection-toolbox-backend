<?php

use Filament\Forms\Components\Field;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Metafori\Core\Data\FuzzyDate;
use Metafori\Core\Enums\DatePrecision;
use Metafori\Core\Filament\Forms\Components\FuzzyDateEndField;
use Metafori\Core\Filament\Forms\Components\FuzzyDateStartField;
use Metafori\Core\Filament\Schemas\Components\FuzzyDateFieldset;

test('sets a name before precision-date state paths are resolved', function () {
    $fieldset = FuzzyDateFieldset::make()->name('acquisition_date');

    expect($fieldset->getName())->toBe('acquisition_date')
        ->and($fieldset->getDefaultChildComponents())->toHaveCount(6);

    $componentNames = array_map(fn ($component) => $component instanceof Field ? $component->getName() : null, $fieldset->getDefaultChildComponents());
    expect($componentNames)->toBe([
        'is_range',
        'precision',
        'start_precision',
        'start',
        'end_precision',
        'end',
    ]);
});

test('dehydrates single fuzzy date', function () {
    $fieldset = FuzzyDateFieldset::make()->name('creation_date');

    $closure = (new ReflectionClass($fieldset))->getProperty('dehydrateStateUsing')->getValue($fieldset);
    $result = $closure([
        'precision' => 'year',
        'is_range' => false,
        'start' => '1995',
    ]);

    expect($result)->toBeInstanceOf(FuzzyDate::class)
        ->and($result->isRange)->toBeFalse()
        ->and($result->startPrecision)->toBe(DatePrecision::Year)
        ->and($result->start->format('Y'))->toBe('1995');
});

test('dehydrates range fuzzy date with independent precisions', function () {
    $fieldset = FuzzyDateFieldset::make()->name('creation_date')->rangeable();

    $closure = (new ReflectionClass($fieldset))->getProperty('dehydrateStateUsing')->getValue($fieldset);
    $result = $closure([
        'is_range' => true,
        'start_precision' => 'year',
        'end_precision' => 'month',
        'start' => '1990',
        'end' => '1995-06',
    ]);

    expect($result)->toBeInstanceOf(FuzzyDate::class)
        ->and($result->isRange)->toBeTrue()
        ->and($result->startPrecision)->toBe(DatePrecision::Year)
        ->and($result->endPrecision)->toBe(DatePrecision::Month)
        ->and($result->start->format('Y'))->toBe('1990')
        ->and($result->end->format('Y-m'))->toBe('1995-06');
});

test('validates four-digit year in start and end fields when dehydrating', function () {
    $startField = FuzzyDateStartField::make('start')
        ->precisionField(fn () => DatePrecision::Year);
    $endField = FuzzyDateEndField::make('end')
        ->precisionField(fn () => DatePrecision::Year);

    $fieldset = FuzzyDateFieldset::make()->name('creation_date');
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;

        public array $data = [
            'precision' => 'year',
        ];
    };
    $schema = Schema::make($livewire)->components([$fieldset]);
    $startField->container($schema);
    $endField->container($schema);

    $startDehydrate = (new ReflectionProperty($startField, 'dehydrateStateUsing'))->getValue($startField);
    $endDehydrate = (new ReflectionProperty($endField, 'dehydrateStateUsing'))->getValue($endField);

    expect($startDehydrate($startField, '1995'))->toBe('1995-01-01')
        ->and($startDehydrate($startField, '95'))->toBeNull()
        ->and($startDehydrate($startField, '19955'))->toBeNull()
        ->and($startDehydrate($startField, 'abcd'))->toBeNull()
        ->and($endDehydrate($endField, '2020'))->toBe('2020-12-31')
        ->and($endDehydrate($endField, '20'))->toBeNull()
        ->and($endDehydrate($endField, 'invalid'))->toBeNull();
});

test('leaves bare 1 to 4 digit year unchanged during hydration', function (string $year) {
    $field = FuzzyDateStartField::make('start')
        ->precisionField(fn () => DatePrecision::Year);

    $fieldset = FuzzyDateFieldset::make()->name('creation_date');
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire)->components([$fieldset]);
    $field->container($schema);

    $field->state($year);
    $field->callAfterStateHydrated();

    expect($field->getState())->toBe($year);
})->with(['5', '95', '995', '1995']);

test('hydrates full date strings to year format when precision is Year', function () {
    $field = FuzzyDateStartField::make('start')
        ->precisionField(fn () => DatePrecision::Year);

    $fieldset = FuzzyDateFieldset::make()->name('creation_date');
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire)->components([$fieldset]);
    $field->container($schema);

    $field->state('1995-05-12');
    $field->callAfterStateHydrated();

    expect($field->getState())->toBe('1995');
});

test('validates range using precision-adjusted boundaries', function (
    string $start,
    string $startPrecision,
    string $end,
    string $endPrecision,
    bool $shouldPass
) {
    $fieldset = FuzzyDateFieldset::make()->name('creation_date')->rangeable();
    $endComponent = collect($fieldset->getDefaultChildComponents())->first(fn ($c) => $c->getName() === 'end');
    $get = function (string $path) use ($start, $startPrecision, $endPrecision) {
        return match ($path) {
            'is_range' => true,
            'start' => $start,
            'start_precision' => $startPrecision,
            'end_precision' => $endPrecision,
            default => null,
        };
    };

    $rulesProperty = new ReflectionProperty($endComponent, 'rules');
    $ruleFactory = $rulesProperty->getValue($endComponent)[0][0];
    $ruleClosure = $ruleFactory($get);

    $failed = false;
    $ruleClosure('end', $end, function () use (&$failed) {
        $failed = true;
    });

    expect(! $failed)->toBe($shouldPass);
})->with([
    'same year with year precision passes' => ['1990', 'year', '1990', 'year', true],
    'same day with day precision passes because end of day is after start of day' => ['1990-01-01', 'day', '1990-01-01', 'day', true],
    'start year and later month of same year passes' => ['1990', 'year', '1990-06', 'month', true],
    'end year before start year fails' => ['1990', 'year', '1989', 'year', false],
    'end day before start day fails' => ['1990-01-02', 'day', '1990-01-01', 'day', false],
    'next day with day precision passes' => ['1990-01-01', 'day', '1990-01-02', 'day', true],
]);
