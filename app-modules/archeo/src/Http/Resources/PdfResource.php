<?php

namespace Metafori\Archeo\Http\Resources;

use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @mixin Media
 */
class PdfResource extends MediaResource
{
    public function __construct(
        $resource,
        protected bool $isAvailable = true,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        return [
            ...$data,
            'is_available' => $this->isAvailable,
            /** @var string */
            'url' => $this->when($this->isAvailable, $data['url']),
            /** @var array<string, string> */
            'conversions' => $this->when($this->isAvailable, $data['conversions']),
        ];
    }
}
