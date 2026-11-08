<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Models\PermissionGroup;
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
            'name' => fake()->firstName(),
            'surname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'permission_group_id' => PermissionGroup::factory(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user uses the application in Czech (the default).
     */
    public function czech(): static
    {
        return $this->state(fn (array $attributes) => [
            'locale' => Locale::Cs,
        ]);
    }

    /**
     * Indicate that the user uses the application in English.
     */
    public function english(): static
    {
        return $this->state(fn (array $attributes) => [
            'locale' => Locale::En,
        ]);
    }

    /**
     * Indicate that the account is disabled and cannot sign in.
     */
    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_enabled' => false,
        ]);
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
