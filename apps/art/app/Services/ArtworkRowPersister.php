<?php

namespace Metafori\Art\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Metafori\Art\Exceptions\ArtworkImportRowException;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImportRun;
use Metafori\Art\Models\Collection;
use Metafori\Art\Support\TranslatableMessage;

class ArtworkRowPersister
{
    private ?int $cachedRunId = null;

    /** @var array<string, array<string, int>> */
    private array $collectionIds = [];

    /**
     * @param  array<string, mixed>  $row
     */
    public function persist(array $row, ArtworkImportRun $run, string $locale): bool
    {
        if ($this->cachedRunId !== $run->id) {
            $this->cachedRunId = $run->id;
            $this->collectionIds = [];
        }

        $resolvedCollections = [];

        $isNew = (new Artwork)->getConnection()->transaction(function () use ($row, $run, $locale, &$resolvedCollections): bool {
            $artwork = Artwork::query()->where('slug', $row['slug'])->lockForUpdate()->first()
                ?? new Artwork(['slug' => $row['slug']]);

            if ($artwork->artwork_import_id !== null && $artwork->artwork_import_id !== $run->artwork_import_id) {
                $artwork->loadMissing('artworkImport');

                throw new ArtworkImportRowException(
                    new TranslatableMessage('art::ui.validation.identifier_already_belongs_to_other_import', [
                        'identifier' => $row['identifier'],
                        'import' => $artwork->artworkImport->file_name ?? new TranslatableMessage('art::ui.validation.another_import'),
                    ]),
                    $artwork->id,
                );
            }

            $isNew = ! $artwork->exists;
            $artwork->identifier = $row['identifier'];
            $artwork->artwork_import_id = $run->artwork_import_id;

            foreach (['title', 'dating'] as $attribute) {
                if ($row[$attribute] === null) {
                    $artwork->forgetTranslation($attribute, $locale);
                } else {
                    $artwork->setTranslation($attribute, $locale, $row[$attribute]);
                }
            }

            $artwork->fill(\array_intersect_key($row, \array_flip([
                'creation_date_start', 'creation_date_end', 'creation_date_settings',
                'work_types', 'object_types', 'mediums', 'techniques', 'acquisition_method',
                'acquisition_date_start', 'acquisition_date_end', 'acquisition_date_settings', 'measurements',
            ])));
            $artwork->save();

            $this->syncAuthors($artwork, $row['authors']);
            $resolvedCollections = $this->syncCollections($artwork, $row['collections'], $locale);

            return $isNew;
        });

        foreach ($resolvedCollections as $title => $collectionId) {
            $this->collectionIds[$locale][$title] = $collectionId;
        }

        return $isNew;
    }

    /** @param list<string> $labels */
    private function syncAuthors(Artwork $artwork, array $labels): void
    {
        $labels = \array_values(\array_unique($labels));
        $existingAuthors = $artwork->authors()->whereNotNull('label')->get();
        $authors = $existingAuthors->keyBy('label');

        foreach ($existingAuthors as $author) {
            if (! \in_array($author->label, $labels, true)) {
                $author->delete();
            }
        }

        foreach ($labels as $sortOrder => $label) {
            $author = $authors->get($label);

            if ($author === null) {
                $artwork->authors()->create(['label' => $label, 'sort_order' => $sortOrder]);
            } elseif ($author->sort_order !== $sortOrder) {
                $author->update(['sort_order' => $sortOrder]);
            }
        }
    }

    /**
     * @param  list<string>  $titles
     * @return array<string, int>
     */
    private function syncCollections(Artwork $artwork, array $titles, string $locale): array
    {
        $collectionIds = [];
        $resolved = [];

        foreach (\array_values(\array_unique($titles)) as $sortOrder => $title) {
            $collectionId = $this->resolveCollectionId($locale, $title);
            $resolved[$title] = $collectionId;
            $collectionIds[$collectionId] = ['sort_order' => $sortOrder];
        }

        $artwork->collections()->sync($collectionIds);

        return $resolved;
    }

    private function resolveCollectionId(string $locale, string $title): int
    {
        if (isset($this->collectionIds[$locale][$title])) {
            return $this->collectionIds[$locale][$title];
        }

        $existingId = Collection::query()->where('title->'.$locale, $title)->value('id');

        if ($existingId !== null) {
            return (int) $existingId;
        }

        return Cache::lock('artwork-import-collection:'.\md5($locale."\0".$title), 10)
            ->block(5, function () use ($locale, $title): int {
                $existingId = Collection::query()->where('title->'.$locale, $title)->value('id');

                if ($existingId !== null) {
                    return (int) $existingId;
                }

                try {
                    return (int) Collection::create(['title' => [$locale => $title]])->getKey();
                } catch (UniqueConstraintViolationException $exception) {
                    $existingId = Collection::query()->where('title->'.$locale, $title)->value('id');

                    if ($existingId !== null) {
                        return (int) $existingId;
                    }

                    throw $exception;
                }
            });
    }
}
