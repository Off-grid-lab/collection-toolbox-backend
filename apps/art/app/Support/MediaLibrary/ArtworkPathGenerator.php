<?php

namespace Metafori\Art\Support\MediaLibrary;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

class ArtworkPathGenerator extends DefaultPathGenerator
{
    public function getPath(Media $media): string
    {
        if (! $media->getCustomProperty('in_place', false)) {
            return parent::getPath($media);
        }

        $directory = \trim((string) $media->getCustomProperty('source_directory', ''), '/\\');

        return $directory !== '' ? $directory.'/' : '';
    }
}
