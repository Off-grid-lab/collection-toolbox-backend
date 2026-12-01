<?php

namespace Metafori\Art\Http\Requests\Api\Concerns;

use Closure;

trait HasArtworkSortRules
{
    /**
     * @return array<string, 'asc'|'desc'>
     */
    public function sorts(): array
    {
        $sortString = $this->validated('sort');

        if (! $sortString) {
            return [];
        }

        return str($sortString)
            ->explode(',')
            ->filter()
            ->mapWithKeys(function (string $sort) {
                $dir = \str_starts_with($sort, '-') ? 'desc' : 'asc';
                $field = \ltrim($sort, '-');

                return [$field => $dir];
            })
            ->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    protected function sortRules(): array
    {
        return [
            /**
             * Sort fields (`id`, `title`, `creation_date`). Supports comma separation for multiple sort fields. Prepend a hyphen (`-`) for descending order.
             *
             * @example -creation_date,title
             */
            'sort' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $allowed = ['id', '-id', 'title', '-title', 'creation_date', '-creation_date'];

                foreach (\explode(',', (string) $value) as $sort) {
                    if (! \in_array($sort, $allowed, true)) {
                        $fail("The {$attribute} field contains an invalid sort value [{$sort}].");

                        return;
                    }
                }
            }],
        ];
    }
}
