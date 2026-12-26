<?php

namespace Database\Factories;

use App\Enums\Language;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '09'.fake()->unique()->numerify('########'),
            'password' => 'password123', // hashed by the model cast
            'role' => UserRole::Borrower,
            'preferred_language' => Language::Ar,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn () => ['role' => UserRole::Owner]);
    }

    public function english(): static
    {
        return $this->state(fn () => ['preferred_language' => Language::En]);
    }
}
