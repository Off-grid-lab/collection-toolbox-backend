<?php

namespace Metafori\Art\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Metafori\Art\Models\ArtworkAuthor;
use Metafori\Core\Http\Resources\PersonResource;

/**
 * @mixin ArtworkAuthor
 */
class ArtworkAuthorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'label' => $this->label,
            'person' => PersonResource::make($this->whenLoaded('person')),
        ];
    }
}
