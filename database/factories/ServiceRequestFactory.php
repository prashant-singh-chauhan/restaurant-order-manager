<?php

namespace Database\Factories;

use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceRequestType;
use App\Models\ServiceRequest;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceRequest>
 */
class ServiceRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $session = TableSession::factory()->create();

        return [
            'session_id' => $session->id,
            'restaurant_id' => $session->restaurant_id,
            'table_id' => $session->table_id,
            'type' => fake()->randomElement(ServiceRequestType::cases()),
            'status' => ServiceRequestStatus::Pending,
        ];
    }

    public function forSession(TableSession $session): static
    {
        return $this->state(fn (array $attributes) => [
            'session_id' => $session->id,
            'restaurant_id' => $session->restaurant_id,
            'table_id' => $session->table_id,
        ]);
    }
}
