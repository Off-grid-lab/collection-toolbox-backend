<?php

namespace Metafori\Art\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Metafori\Art\Models\Collection;

class CollectionRepository
{
    public function findOrFail(int $id): Collection
    {
        return Collection::query()
            ->published()
            ->withCount('artworks')
            ->withDatespan()
            ->with('category')
            ->findOrFail($id);
    }

    public function featured(): EloquentCollection
    {
        return Collection::query()
            ->published()
            ->where('is_featured', true)
            ->withCount('artworks')
            ->with([
                'category',
                'previewArtworks' => fn ($query) => $query->limit(8),
            ])
            ->orderByDesc('published_at')
            ->orderBy('id')
            ->get();
    }

    public function paginate(
        array $sorts,
        string $locale,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = Collection::query()
            ->published()
            ->where('is_featured', false)
            ->withCount('artworks')
            ->with([
                'category',
                'previewArtworks' => fn ($query) => $query->limit(1),
            ]);

        foreach ($sorts as $field => $dir) {
            if ((new Collection)->isTranslatableAttribute($field)) {
                $query->orderByRaw("LOWER({$field}->>?) {$dir}", [$locale]);
            } else {
                $query->orderBy($field, $dir);
            }
        }

        return $query->orderBy('id')->paginate($perPage);
    }
}
