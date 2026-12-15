<?php

namespace Metafori\Art\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Metafori\Art\Contracts\ArtworkImporter;
use Metafori\Art\Database\Seeders\DatabaseSeeder;
use Metafori\Art\Filament\Components\RunErrorsTable;
use Metafori\Art\Lidice\Services\ArtworkCsvSynchronizer;
use Metafori\Art\Listeners\StoreMediaImageDimensionsListener;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Art\Models\Collection;
use Metafori\Art\Observers\ArtworkAuthorObserver;
use Metafori\Art\Observers\CollectionObserver;
use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;
use Spatie\MediaLibrary\Conversions\Events\ConversionWillStartEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('DatabaseSeeder', DatabaseSeeder::class);
        $this->app->bind(ArtworkImporter::class, ArtworkCsvSynchronizer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'art');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'art');

        ArtworkAuthor::observe(ArtworkAuthorObserver::class);
        Collection::observe(CollectionObserver::class);
        Livewire::component('art.run-errors-table', RunErrorsTable::class);

        Event::listen(ConversionWillStartEvent::class, StoreMediaImageDimensionsListener::class);
        Event::listen(ConversionHasBeenCompletedEvent::class, StoreMediaImageDimensionsListener::class);
    }
}
