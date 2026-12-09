<?php

namespace Metafori\Art\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;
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
                'artworks' => fn (Relation $query) => $this->previewArtworksQuery($query, 8),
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
                'artworks' => fn (Relation $query) => $this->previewArtworksQuery($query, 1),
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

    private function previewArtworksQuery(Relation $query, int $limit): Relation
    {
        return $query
            ->whereHas('media', fn ($query) => $query->where('collection_name', 'images'))
            ->with(['media' => fn ($query) => $query->where('collection_name', 'images')->orderBy('order_column')->orderBy('id')->limit(1)])
            ->orderBy('artwork_collection.sort_order')
            ->limit($limit);
    }
}
