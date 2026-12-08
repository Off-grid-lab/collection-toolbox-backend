<?php

namespace Metafori\Art\Observers;

use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;

class CollectionObserver
{
    public function deleting(Collection $collection): void
    {
        $collection->load('artworks:id');
    }

    public function deleted(Collection $collection): void
    {
        if (! $collection->relationLoaded('artworks')) {
            return;
        }

        $artworkIds = $collection->artworks->modelKeys();

        if ($artworkIds === []) {
            return;
        }

        $artworks = Artwork::query()
            ->with(['authors', 'collections'])
            ->whereKey($artworkIds)
            ->get();

        (new Artwork)->queueMakeSearchable($artworks);
    }
}
