<?php

namespace Metafori\Art\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Metafori\Art\Models\Artwork;
use Metafori\Core\Http\Resources\EnumResource;

/**
 * @mixin Artwork
 */
class ArtworkResource extends JsonApiResource
{
    /**
     * @var array<string, class-string<JsonApiResource>>
     */
    public $relationships = [
        'collections' => CollectionResource::class,
        'media' => MediaResource::class,
    ];

    /**
     * Transform the resource into an array of attributes.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'identifier' => $this->identifier,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'dating' => $this->dating,
            'creation_date' => $this->creation_date,
            'work_types' => $this->work_types?->map(fn ($item) => EnumResource::collection([$item]))->values()->all() ?? [],
            'object_types' => $this->object_types?->map(fn ($item) => EnumResource::collection([$item]))->values()->all() ?? [],
            'mediums' => $this->mediums?->map(fn ($item) => EnumResource::collection([$item]))->values()->all() ?? [],
            'techniques' => $this->techniques?->map(fn ($item) => EnumResource::collection([$item]))->values()->all() ?? [],
            'acquisition_method' => EnumResource::make($this->acquisition_method),
            'acquisition_date' => $this->acquisition_date,
            'measurements' => MeasurementResource::collection($this->measurements ?? []),
            'measurement_note' => $this->measurement_note,
            'thumbnail' => $this->whenLoaded('media', function () use ($request) {
                $media = $this->getFirstMedia('images');

                return $media ? MediaResource::make($media)->toAttributes($request) : null;
            }),
            'authors' => ArtworkAuthorResource::collection($this->whenLoaded('authors')),
        ];
    }
}
