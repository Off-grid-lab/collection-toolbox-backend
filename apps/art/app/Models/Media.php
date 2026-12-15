<?php

namespace Metafori\Art\Models;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

class Media extends BaseMedia
{
    /**
     * Resolve a browser-accessible URL for this media item or conversion,
     * using a temporary signed URL when the underlying disk supports it.
     */
    public function resolveUrl(string $conversionName = ''): string
    {
        $diskName = $conversionName !== ''
            ? ($this->conversions_disk ?: $this->disk)
            : $this->disk;

        if (Storage::disk($diskName)->providesTemporaryUrls()) {
            return $this->getTemporaryUrl(conversionName: $conversionName);
        }

        return $this->getUrl($conversionName);
    }

    /**
     * Determine whether the media file is a JPEG 2000 (JP2) format.
     */
    public function isJp2(): bool
    {
        $extension = \mb_strtolower(\pathinfo((string) $this->file_name, PATHINFO_EXTENSION));

        return \in_array($this->mime_type, ['image/jp2', 'image/jpx', 'image/jpm', 'image/jpeg2000', 'image/jpeg2000-image'], true)
            || \in_array($extension, ['jp2', 'j2k', 'jpf', 'jpx', 'jpm'], true);
    }

    /**
     * Determine whether the media file is in an image format that browsers do not natively support (e.g. JP2, TIFF).
     */
    public function isBrowserUnsupportedFormat(): bool
    {
        $extension = \mb_strtolower(\pathinfo((string) $this->file_name, PATHINFO_EXTENSION));

        return $this->isJp2()
            || $this->mime_type === 'image/tiff'
            || \in_array($extension, ['tif', 'tiff'], true);
    }

    /**
     * Get a browser-displayable thumbnail URL, or null if it cannot be displayed in a browser yet.
     */
    public function getAdminThumbUrl(): ?string
    {
        if ($this->hasGeneratedConversion('thumb')) {
            return $this->resolveUrl('thumb');
        }

        if ($this->hasGeneratedConversion('web')) {
            return $this->resolveUrl('web');
        }

        if ($this->isBrowserUnsupportedFormat()) {
            return null;
        }

        return $this->resolveUrl();
    }

    /**
     * Get a browser-displayable web preview URL, or null if it cannot be displayed in a browser yet.
     */
    public function getAdminWebUrl(): ?string
    {
        if ($this->hasGeneratedConversion('web')) {
            return $this->resolveUrl('web');
        }

        if ($this->hasGeneratedConversion('thumb')) {
            return $this->resolveUrl('thumb');
        }

        if ($this->isBrowserUnsupportedFormat()) {
            return null;
        }

        return $this->resolveUrl();
    }
}
