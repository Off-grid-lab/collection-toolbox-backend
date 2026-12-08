<?php

namespace Metafori\Art\Observers;

use Illuminate\Support\Collection as SupportCollection;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;
use WeakMap;

class CollectionObserver
{
    /** @var WeakMap<Collection, SupportCollection<int, mixed>>|null */
    private static ?WeakMap $affectedArtworkIds = null;

    public function deleting(Collection $collection): void
    {
        self::$affectedArtworkIds ??= new WeakMap;
        self::$affectedArtworkIds[$collection] = $collection->artworks()->pluck('artworks.id');
    }

    public function deleted(Collection $collection): void
    {
        if (self::$affectedArtworkIds === null || ! isset(self::$affectedArtworkIds[$collection])) {
            return;
        }

        $artworkIds = self::$affectedArtworkIds[$collection];
        unset(self::$affectedArtworkIds[$collection]);

        if ($artworkIds->isEmpty()) {
            return;
        }

        $artworks = Artwork::query()
            ->with(['authors', 'collections'])
            ->whereKey($artworkIds)
            ->get();

        $artworks->first()?->queueMakeSearchable($artworks);
    }
}
