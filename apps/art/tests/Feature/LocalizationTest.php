<?php

use Illuminate\Support\Facades\App;
use Metafori\Art\Enums\AcquisitionMethod;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Enums\MeasurementType;
use Metafori\Art\Enums\Medium;
use Metafori\Art\Enums\ObjectType;
use Metafori\Art\Enums\Technique;
use Metafori\Art\Enums\WorkType;
use Metafori\Art\Filament\Resources\ArtworkImports\ArtworkImportResource;
use Metafori\Art\Filament\Resources\ArtworkImports\Pages\ViewArtworkImport;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\ArtworksRelationManager;
use Metafori\Art\Filament\Resources\ArtworkImports\RelationManagers\RunsRelationManager;
use Metafori\Art\Filament\Resources\Artworks\ArtworkResource;
use Metafori\Art\Filament\Resources\Artworks\Pages\EditArtwork;
use Metafori\Art\Filament\Resources\Artworks\RelationManagers\MediaRelationManager;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImport;

dataset('locales', ['cs', 'sk', 'en']);

test('art enums provide translated labels for all locales', function (string $locale) {
    App::setLocale($locale);

    $enumClasses = [
        AcquisitionMethod::class,
        MeasurementType::class,
        Medium::class,
        ObjectType::class,
        Technique::class,
        WorkType::class,
        ArtworkImportRunStatus::class,
    ];

    foreach ($enumClasses as $enumClass) {
        foreach ($enumClass::cases() as $case) {
            $label = $case->getLabel();

            expect($label)->toBeString()
                ->and($label)->not->toBeEmpty()
                ->and($label)->not->toStartWith('art::enums.');
        }
    }
})->with('locales');

test('specific enum labels match expected translations', function (string $locale, string $expectedDonation, string $expectedCompleted, string $expectedDrawing) {
    App::setLocale($locale);

    expect(AcquisitionMethod::Donation->getLabel())->toBe($expectedDonation)
        ->and(ArtworkImportRunStatus::Completed->getLabel())->toBe($expectedCompleted)
        ->and(WorkType::Drawing->getLabel())->toBe($expectedDrawing);
})->with([
    ['cs', 'dar', 'Dokončeno', 'kresba'],
    ['sk', 'dar', 'Dokončené', 'kresba'],
    ['en', 'donation', 'Completed', 'drawing'],
]);

test('art filament resources provide translated labels for all locales', function (string $locale) {
    App::setLocale($locale);

    $resources = [
        ArtworkResource::class,
        ArtworkImportResource::class,
    ];

    foreach ($resources as $resource) {
        expect($resource::getModelLabel())->toBeString()->and($resource::getModelLabel())->not->toStartWith('art::ui.')
            ->and($resource::getPluralModelLabel())->toBeString()->and($resource::getPluralModelLabel())->not->toStartWith('art::ui.')
            ->and($resource::getNavigationLabel())->toBeString()->and($resource::getNavigationLabel())->not->toStartWith('art::ui.');
    }
})->with('locales');

test('specific resource labels match expected translations', function (string $locale, string $artworkLabel, string $importLabel) {
    App::setLocale($locale);

    expect(ArtworkResource::getModelLabel())->toBe($artworkLabel)
        ->and(ArtworkImportResource::getModelLabel())->toBe($importLabel);
})->with([
    ['cs', 'Dílo', 'Import'],
    ['sk', 'Dielo', 'Import'],
    ['en', 'Artwork', 'Import'],
]);

test('runs relation manager title is translated for all locales', function (string $locale, string $expectedTitle) {
    App::setLocale($locale);

    $import = new ArtworkImport;
    $title = RunsRelationManager::getTitle($import, ViewArtworkImport::class);

    expect($title)->toBe($expectedTitle);
})->with([
    ['cs', 'Běhy importu'],
    ['sk', 'Behy importu'],
    ['en', 'Runs'],
]);

test('artworks relation manager title is translated for all locales', function (string $locale, string $expectedTitle) {
    App::setLocale($locale);

    $import = new ArtworkImport;
    $title = ArtworksRelationManager::getTitle($import, ViewArtworkImport::class);

    expect($title)->toBe($expectedTitle);
})->with([
    ['cs', 'Díla'],
    ['sk', 'Diela'],
    ['en', 'Artworks'],
]);

test('media relation manager title is translated for all locales', function (string $locale, string $expectedTitle) {
    App::setLocale($locale);

    $artwork = new Artwork;
    $title = MediaRelationManager::getTitle($artwork, EditArtwork::class);

    expect($title)->toBe($expectedTitle);
})->with([
    ['cs', 'Média'],
    ['sk', 'Médiá'],
    ['en', 'Media'],
]);

test('translation keys have full parity across cs, sk, and en files', function () {
    $locales = ['cs', 'sk', 'en'];
    $files = ['ui.php', 'enums.php'];

    foreach ($files as $file) {
        $loaded = [];
        foreach ($locales as $locale) {
            $path = base_path("lang/{$locale}/{$file}");
            expect(file_exists($path))->toBeTrue();
            $loaded[$locale] = require $path;
        }

        $enKeys = array_keys(Arr::dot($loaded['en']));
        $csKeys = array_keys(Arr::dot($loaded['cs']));
        $skKeys = array_keys(Arr::dot($loaded['sk']));

        expect(array_diff($enKeys, $csKeys))->toBeEmpty()
            ->and(array_diff($csKeys, $enKeys))->toBeEmpty()
            ->and(array_diff($enKeys, $skKeys))->toBeEmpty()
            ->and(array_diff($skKeys, $enKeys))->toBeEmpty();
    }
});

test('validation missing csv columns error message is translated for all locales', function (string $locale, string $expectedPrefix) {
    App::setLocale($locale);

    $translated = __('art::ui.validation.missing_csv_columns', ['columns' => 'rozměry']);

    expect($translated)->toStartWith($expectedPrefix)
        ->and($translated)->toContain('rozměry');
})->with([
    ['cs', 'V CSV souboru chybí povinné sloupce:'],
    ['sk', 'V CSV súbore chýbajú povinné stĺpce:'],
    ['en', 'Missing CSV columns:'],
]);

test('row validation error messages are translated for all locales', function (string $locale, string $key, array $replace, string $expectedSubstring) {
    App::setLocale($locale);

    $translated = __('art::ui.validation.'.$key, $replace);

    expect($translated)->toContain($expectedSubstring);
})->with([
    ['cs', 'unknown_value_in_column', ['value' => 'neznama', 'column' => 'druh'], 'Neznámá hodnota \'neznama\' ve sloupci \'druh\'.'],
    ['sk', 'unknown_value_in_column', ['value' => 'neznama', 'column' => 'druh'], 'Neznáma hodnota \'neznama\' v stĺpci \'druh\'.'],
    ['en', 'unknown_value_in_column', ['value' => 'unknown', 'column' => 'type'], 'Unknown value \'unknown\' in column \'type\'.'],
    ['cs', 'invalid_year_in_column', ['year' => 'abcd', 'column' => 'rok'], 'Neplatný rok \'abcd\' ve sloupci \'rok\'.'],
    ['sk', 'invalid_year_in_column', ['year' => 'abcd', 'column' => 'rok'], 'Neplatný rok \'abcd\' v stĺpci \'rok\'.'],
    ['en', 'invalid_year_in_column', ['year' => 'abcd', 'column' => 'year'], 'Invalid year \'abcd\' in column \'year\'.'],
    ['cs', 'inventory_number_required', [], 'Inventární číslo je povinné.'],
    ['sk', 'inventory_number_required', [], 'Inventárne číslo je povinné.'],
    ['en', 'inventory_number_required', [], 'Inventory number is required.'],
    ['cs', 'import_file_name_already_exists', ['filename' => 'test.csv'], 'Import se souborem \'test.csv\' již existuje.'],
    ['sk', 'import_file_name_already_exists', ['filename' => 'test.csv'], 'Import so súborom \'test.csv\' už existuje.'],
    ['en', 'import_file_name_already_exists', ['filename' => 'test.csv'], 'An import with file \'test.csv\' already exists.'],
]);
