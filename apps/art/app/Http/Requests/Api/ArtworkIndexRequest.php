<?php

namespace Metafori\Art\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Metafori\Art\Http\Requests\Api\Concerns\HasArtworkSortRules;
use Metafori\Art\Http\Requests\Api\Concerns\HasFilterRules;

class ArtworkIndexRequest extends FormRequest
{
    use HasArtworkSortRules;
    use HasFilterRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->filterRules(),
            ...$this->sortRules(),

            /**
             * Page number for pagination.
             */
            'page' => ['nullable', 'integer', 'min:1'],

            /**
             * Number of items per page.
             */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
