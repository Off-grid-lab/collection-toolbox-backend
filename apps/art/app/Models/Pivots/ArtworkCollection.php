<?php

namespace Metafori\Art\Models\Pivots;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Metafori\Art\Models\Artwork;

/**
 * @property-read Artwork|null $artwork
 */
class ArtworkCollection extends Pivot
{
    protected $table = 'artwork_collection';

    protected static function booted(): void
    {
        $sync = function (ArtworkCollection $pivot): void {
            $pivot->artwork?->load(['authors', 'collections'])->searchable();
        };

        static::created($sync);
        static::deleted($sync);
    }

    /**
     * @return BelongsTo<Artwork, $this>
     */
    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }
}
