<?php

namespace Metafori\Art\Services;

use Metafori\Art\Exceptions\ArtworkImportRowException;
use Metafori\Art\Models\Artwork;
use Metafori\Art\Models\ArtworkImportRun;
use Metafori\Art\Models\Collection;
use Metafori\Art\Support\TranslatableMessage;

class ArtworkRowPersister
{
    /**
     * @param  array<string, mixed>  $row
     */
    public function persist(array $row, ArtworkImportRun $run, string $locale): bool
    {
        return (new Artwork)->getConnection()->transaction(function () use ($row, $run, $locale): bool {
            $artwork = Artwork::query()->with('artworkImport')->where('slug', $row['slug'])->lockForUpdate()->first()
                ?? new Artwork(['slug' => $row['slug']]);

            if ($artwork->artwork_import_id !== null && $artwork->artwork_import_id !== $run->artwork_import_id) {
                throw new ArtworkImportRowException(
                    new TranslatableMessage('art::ui.validation.identifier_already_belongs_to_other_import', [
                        'identifier' => $row['identifier'],
                        'import' => $artwork->artworkImport->file_name ?? 'art::ui.validation.another_import',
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
            $this->syncCollections($artwork, $row['collections'], $locale);

            return $isNew;
        });
    }

    /** @param list<string> $labels */
    private function syncAuthors(Artwork $artwork, array $labels): void
    {
        $labels = \array_values(\array_unique($labels));
        $authors = $artwork->authors()->whereNotNull('label')->get()->keyBy('label');
        $deleteQuery = $artwork->authors()->whereNotNull('label');

        if ($labels !== []) {
            $deleteQuery->whereNotIn('label', $labels);
        }

        $deleteQuery->delete();

        foreach ($labels as $sortOrder => $label) {
            $author = $authors->get($label);

            if ($author === null) {
                $artwork->authors()->create(['label' => $label, 'sort_order' => $sortOrder]);
            } elseif ($author->sort_order !== $sortOrder) {
                $author->update(['sort_order' => $sortOrder]);
            }
        }
    }

    /** @param list<string> $titles */
    private function syncCollections(Artwork $artwork, array $titles, string $locale): void
    {
        $collectionIds = [];

        foreach (\array_values(\array_unique($titles)) as $sortOrder => $title) {
            $collection = Collection::query()->where('title->'.$locale, $title)->first()
                ?? Collection::create(['title' => [$locale => $title]]);
            $collectionIds[$collection->getKey()] = ['sort_order' => $sortOrder];
        }

        $artwork->collections()->sync($collectionIds);
    }
}
