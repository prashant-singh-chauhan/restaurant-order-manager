<?php

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TableSession>
 */
class TableSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'table_id' => Table::factory(),
            'restaurant_id' => fn (array $attributes) => Table::withoutGlobalScopes()
                ->findOrFail($attributes['table_id'])->restaurant_id,
            'status' => SessionStatus::Open,
            'share_code' => (string) fake()->numberBetween(1000, 9999),
            'last_activity_at' => now(),
        ];
    }

    public function forTable(Table $table): static
    {
        return $this->state(fn (array $attributes) => [
            'table_id' => $table->id,
            'restaurant_id' => $table->restaurant_id,
        ]);
    }

    /**
     * Authorise a device with a known raw token so a test can present it as the
     * cookie. The server stores only the hash.
     */
    public function withToken(string $token): static
    {
        return $this->afterCreating(function (TableSession $session) use ($token) {
            $session->devices()->create(['token_hash' => hash('sha256', $token)]);
        });
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SessionStatus::Closed,
            'closed_at' => now(),
        ]);
    }

    public function billRequested(): static
    {
        return $this->state(fn (array $attributes) => ['status' => SessionStatus::BillRequested]);
    }
}
