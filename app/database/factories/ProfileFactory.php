<?php

namespace Database\Factories;

use App\Models\Profile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'description' => fake()->sentence(),
        ];
    }

    /** Perfil de administración total (is_admin no es asignable masivamente). */
    public function admin(): static
    {
        return $this->afterMaking(fn (Profile $p) => $p->is_admin = true);
    }
}
