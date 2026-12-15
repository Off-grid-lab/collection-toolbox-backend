<?php

namespace Metafori\Art\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Metafori\Art\Enums\ArtworkImportRunStatus;
use Metafori\Art\Support\TranslatableMessage;

/**
 * @property int $id
 * @property int $artwork_import_id
 * @property string $file_name
 * @property string $path
 * @property string $disk
 * @property string|null $storage_directory
 * @property bool $delete_missing
 * @property ArtworkImportRunStatus $status
 * @property array<string, mixed>|null $result
 * @property string|null $error
 * @property array<string, mixed>|null $media_summary
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ArtworkImport $artworkImport
 * @property-read EloquentCollection<int, ArtworkImportRunError> $errors
 */
class ArtworkImportRun extends Model
{
    protected $fillable = [
        'artwork_import_id',
        'file_name',
        'path',
        'disk',
        'storage_directory',
        'delete_missing',
        'status',
        'result',
        'error',
        'media_summary',
        'started_at',
        'finished_at',
    ];

    public function casts(): array
    {
        return [
            'status' => ArtworkImportRunStatus::class,
            'delete_missing' => 'boolean',
            'result' => 'array',
            'media_summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ArtworkImport, $this>
     */
    public function artworkImport(): BelongsTo
    {
        return $this->belongsTo(ArtworkImport::class, 'artwork_import_id');
    }

    /**
     * @return HasMany<ArtworkImportRunError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(ArtworkImportRunError::class, 'artwork_import_run_id');
    }

    protected function error(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => filled($value) ? TranslatableMessage::translate($value) : null,
            set: fn (mixed $value): ?string => $value instanceof TranslatableMessage ? $value->toJson() : $value,
        );
    }
}
