<?php

namespace Metafori\Art\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @mixin Collection
 */
class CollectionResource extends JsonApiResource
{
    /**
     * @var array<string, class-string<JsonApiResource>>
     */
    public $relationships = [
        'category' => CollectionCategoryResource::class,
    ];

    /**
     * Transform the resource into an array of attributes.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'summary' => $this->summary,
            'author' => $this->author,
            'datespan' => $this->when($this->hasDatespan(), fn () => $this->datespan),
            'published_at' => $this->published_at,
            'is_featured' => $this->is_featured,
            'artworks_count' => $this->whenCounted('artworks'),
            'images' => $this->whenLoaded('artworks', fn () => $this->artworks
                ->map(fn (Artwork $artwork) => $artwork->getFirstMedia('images'))
                ->filter()
                ->values()
                ->map(fn (Media $media) => MediaResource::make($media)->toAttributes($request))
            ),
        ];
    }
}
