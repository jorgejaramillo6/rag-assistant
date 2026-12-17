<?php

namespace Database\Factories;

use App\Enums\Menu;
use App\Enums\ResourceAccess;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Usuario con perfil de administración total. */
    public function admin(): static
    {
        return $this->state(['profile_id' => Profile::factory()->admin()]);
    }

    /**
     * Usuario con un perfil nuevo que ve estos menús y accede a estos recursos.
     *
     * @param  array<string, ResourceAccess>  $resources  [collection_id => nivel]
     * @param  list<Menu>|null  $menus  null = los menús principales (documentos y asistente)
     */
    public function withProfile(array $resources = [], ?array $menus = null): static
    {
        return $this->state(function () use ($resources, $menus) {
            $profile = Profile::factory()->create();
            $profile->syncMenus($menus ?? [Menu::Documents, Menu::Chat]);
            $profile->syncResources($resources);

            return ['profile_id' => $profile->id];
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
