<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'guard_name' => config('auth.defaults.guard', 'web'),
        ];
    }

    public function named(RoleName $role): static
    {
        return $this->state(fn (): array => [
            'name' => $role->value,
            'guard_name' => config('auth.defaults.guard', 'web'),
        ]);
    }
}
