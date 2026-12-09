<?php

namespace Metafori\Art\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Metafori\Art\Models\ArtworkImportRunError;

/**
 * @extends Factory<ArtworkImportRunError>
 */
class ArtworkImportRunErrorFactory extends Factory
{
    protected $model = ArtworkImportRunError::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'artwork_import_run_id' => null,
            'row' => fake()->numberBetween(2, 500),
            'identifier' => fake()->bothify('ART-####'),
            'artwork_id' => null,
            'message' => fake()->sentence(),
        ];
    }
}
