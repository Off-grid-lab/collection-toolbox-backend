<?php

namespace Metafori\Art\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Collection as SupportCollection;
use Metafori\Art\Models\Media;

/**
 * @mixin Media
 */
class MediaResource extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'name' => $this->name,
            'file_name' => $this->file_name,
            'human_readable_size' => $this->human_readable_size,
            'mime_type' => $this->mime_type,
            'url' => $this->getUrl(),
            'conversions' => $this->getConversions(),
        ];
    }

    protected function getUrl(): string
    {
        return $this->resource->resolveUrl();
    }

    /**
     * @return array<string, array{url: string, width: ?int, height: ?int}>
     */
    protected function getConversions(): array
    {
        return $this->getGeneratedConversions()
            ->map(function (bool $hasGeneratedConversion, string $conversionName): array {
                $width = $this->getCustomProperty("conversions.{$conversionName}.width");
                $height = $this->getCustomProperty("conversions.{$conversionName}.height");

                return [
                    'url' => $this->resource->resolveUrl($conversionName),
                    'width' => \is_numeric($width) ? (int) $width : null,
                    'height' => \is_numeric($height) ? (int) $height : null,
                ];
            })
            ->all();
    }

    /**
     * @return SupportCollection<string, bool>
     */
    protected function getGeneratedConversions(): SupportCollection
    {
        return $this->resource->getGeneratedConversions()->filter();
    }
}
