<?php

namespace Database\Factories;

use App\Models\DocumentCollection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentCollection>
 */
class DocumentCollectionFactory extends Factory
{
    protected $model = DocumentCollection::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
        ];
    }
}
