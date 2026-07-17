<?php

namespace Database\Factories;

use App\Models\Restaurant;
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
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'pin' => null,
            'restaurant_id' => null,
            'outlet_id' => null,
            'zone' => null,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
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

    /**
     * Attach the user to an existing restaurant (tenant staff).
     */
    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => ['restaurant_id' => $restaurant->id]);
    }

    /**
     * Give the user a login PIN (waiter / kitchen surfaces). Hashed via cast.
     */
    public function withPin(string $pin = '1234'): static
    {
        return $this->state(fn (array $attributes) => ['pin' => $pin]);
    }

    /**
     * Assign a Spatie role after creation. The role must already exist
     * (seed RoleSeeder first).
     */
    public function role(string $name): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($name));
    }
}
