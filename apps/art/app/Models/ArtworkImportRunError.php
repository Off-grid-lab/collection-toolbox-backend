<?php

namespace Metafori\Art\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Metafori\Art\Database\Factories\ArtworkImportRunErrorFactory;
use Metafori\Art\Support\TranslatableMessage;

/**
 * @property int $id
 * @property int $artwork_import_run_id
 * @property int|null $row
 * @property string|null $identifier
 * @property int|null $artwork_id
 * @property string $message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ArtworkImportRun $run
 * @property-read Artwork|null $artwork
 */
class ArtworkImportRunError extends Model
{
    use HasFactory;

    protected $fillable = [
        'artwork_import_run_id',
        'row',
        'identifier',
        'artwork_id',
        'message',
    ];

    protected static function newFactory(): ArtworkImportRunErrorFactory
    {
        return ArtworkImportRunErrorFactory::new();
    }

    public function casts(): array
    {
        return [
            'row' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ArtworkImportRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ArtworkImportRun::class, 'artwork_import_run_id');
    }

    /**
     * @return BelongsTo<Artwork, $this>
     */
    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class, 'artwork_id');
    }

    protected function message(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => TranslatableMessage::translate($value),
            set: fn (mixed $value): string => $value instanceof TranslatableMessage ? $value->toJson() : (string) $value,
        );
    }
}
