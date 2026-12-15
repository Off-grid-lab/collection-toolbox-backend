<?php

namespace Metafori\Art\Models;

use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;
use WeakMap;

/**
 * @property int $id
 * @property string $file_name
 * @property string|null $storage_directory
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
        'storage_directory',
        'delete_missing',
    ];

    protected static function booted(): void
    {
        /** @var WeakMap<self, Closure(): void> $pendingCleanups */
        $pendingCleanups = new WeakMap;

        static::deleting(function (self $import) use ($pendingCleanups): void {
            unset($pendingCleanups[$import]);

            $files = $import->runs()
                ->get(['disk', 'path'])
                ->map(fn (ArtworkImportRun $run): array => ['disk' => $run->disk, 'path' => $run->path])
                ->unique(fn (array $file): string => $file['disk'].':'.$file['path'])
                ->values()
                ->all();

            if ($files === []) {
                return;
            }

            $pendingCleanups[$import] = function () use ($files): void {
                foreach ($files as $file) {
                    try {
                        Storage::disk($file['disk'])->delete($file['path']);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            };
        });

        static::deleted(function (self $import) use ($pendingCleanups): void {
            if (! isset($pendingCleanups[$import])) {
                return;
            }

            $cleanup = $pendingCleanups[$import];
            unset($pendingCleanups[$import]);

            $import->getConnection()->afterCommit($cleanup);
        });
    }

    public function casts(): array
    {
        return [
            'delete_missing' => 'boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStorageDirectoryOptions(): array
    {
        $diskName = (string) config('art.media_inbox_disk', 'media-inbox');
        $storage = Storage::disk($diskName);

        if (config("filesystems.disks.{$diskName}.driver") === 'local' && ! File::isDirectory($storage->path(''))) {
            return [];
        }

        $options = ['' => __('art::ui.options.root_storage_directory')];

        foreach ($storage->directories() as $dir) {
            $rel = \trim(\str_replace('\\', '/', $dir), '/');
            $options[$rel] = $rel;

            foreach ($storage->directories($rel) as $subDir) {
                $subRel = \trim(\str_replace('\\', '/', $subDir), '/');
                $options[$subRel] = $subRel;
            }
        }

        return $options;
    }

    /**
     * @return HasMany<ArtworkImportRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ArtworkImportRun::class, 'artwork_import_id');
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
