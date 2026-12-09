<?php

namespace Metafori\Art\Models;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @property int $id
 * @property string $file_name
 * @property bool $delete_missing
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EloquentCollection<int, ArtworkImportRun> $runs
 * @property-read ArtworkImportRun|null $latestRun
 * @property-read EloquentCollection<int, Artwork> $artworks
 * @property-read EloquentCollection<int, ArtworkImportRunError> $errors
 */
class ArtworkImport extends Model
{
    protected $fillable = [
        'file_name',
        'delete_missing',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $import): void {
            $files = $import->runs()
                ->get(['disk', 'path'])
                ->map(fn (ArtworkImportRun $run): array => ['disk' => $run->disk, 'path' => $run->path])
                ->unique(fn (array $file): string => $file['disk'].':'.$file['path'])
                ->values()
                ->all();

            if ($files === []) {
                return;
            }

            $import->getConnection()->afterCommit(function () use ($files): void {
                foreach ($files as $file) {
                    try {
                        Storage::disk($file['disk'])->delete($file['path']);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            });
        });
    }

    public function casts(): array
    {
        return [
            'delete_missing' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ArtworkImportRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ArtworkImportRun::class, 'artwork_import_id')->latest('id');
    }

    /**
     * @return HasOne<ArtworkImportRun, $this>
     */
    public function latestRun(): HasOne
    {
        return $this->hasOne(ArtworkImportRun::class, 'artwork_import_id')->latestOfMany();
    }

    /**
     * @return HasMany<Artwork, $this>
     */
    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class, 'artwork_import_id');
    }

    /**
     * @return HasManyThrough<ArtworkImportRunError, ArtworkImportRun, $this>
     */
    public function errors(): HasManyThrough
    {
        return $this->hasManyThrough(ArtworkImportRunError::class, ArtworkImportRun::class);
    }
}
