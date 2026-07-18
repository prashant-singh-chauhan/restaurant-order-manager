<?php

namespace Database\Factories;

use App\Enums\OrderItemStatus;
use App\Enums\Station;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $order = Order::factory()->create();
        $item = MenuItem::factory()->create(['restaurant_id' => $order->restaurant_id]);

        return [
            'order_id' => $order->id,
            'restaurant_id' => $order->restaurant_id,
            'item_id' => $item->id,
            'item_name_snapshot' => $item->translate('name') ?? 'Item',
            'unit_price' => $item->price,
            'qty' => 1,
            'addons' => null,
            'status' => OrderItemStatus::Placed,
            'station' => Station::Kitchen,
        ];
    }

    public function forOrder(Order $order): static
    {
        return $this->state(fn (array $attributes) => [
            'order_id' => $order->id,
            'restaurant_id' => $order->restaurant_id,
        ]);
    }
}
