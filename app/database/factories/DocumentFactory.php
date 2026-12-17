<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'collection_id' => DocumentCollection::factory(),
            'original_name' => fake()->word().'.pdf',
            'path' => 'documents/'.fake()->uuid().'.pdf',
            'sha256' => hash('sha256', fake()->unique()->uuid()),
            'size_bytes' => fake()->numberBetween(10_000, 500_000),
            'pages' => fake()->numberBetween(1, 30),
            'status' => DocumentStatus::Ready,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => DocumentStatus::Pending, 'pages' => null]);
    }
}
