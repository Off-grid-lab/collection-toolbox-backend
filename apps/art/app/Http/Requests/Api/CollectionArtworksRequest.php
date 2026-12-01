<?php

namespace Metafori\Art\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Metafori\Art\Http\Requests\Api\Concerns\HasArtworkSortRules;

class CollectionArtworksRequest extends FormRequest
{
    use HasArtworkSortRules;

    public function authorize(): bool
    {
        return true;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 15);
    }

    public function rules(): array
    {
        return [
            ...$this->sortRules(),
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
