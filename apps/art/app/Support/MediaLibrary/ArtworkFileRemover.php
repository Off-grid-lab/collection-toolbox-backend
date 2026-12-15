<?php

namespace Metafori\Art\Support\MediaLibrary;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\FileRemover\DefaultFileRemover;

class ArtworkFileRemover extends DefaultFileRemover
{
    public function removeAllFiles(Media $media): void
    {
        if (! $media->getCustomProperty('in_place', false)) {
            parent::removeAllFiles($media);

            return;
        }

        $conversionsDisk = $media->conversions_disk ?: $media->disk;

        $this->removeFromConversionsDirectory($media, $conversionsDisk);
        $this->removeFromResponsiveImagesDirectory($media, $conversionsDisk);
    }
}
