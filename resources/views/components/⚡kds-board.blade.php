<?php

use App\Actions\UpdateOrderItemStatus;
use App\Enums\OrderItemStatus;
use App\Enums\Station;
use App\Models\OrderItem;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $station = 'kitchen';

    /**
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $restaurant = auth()->user()->restaurant_id;

        return [
            "echo-private:restaurant.{$restaurant}.kds.{$this->station},.App\\Events\\OrderRoundPlaced" => '$refresh',
            "echo-private:restaurant.{$restaurant}.kds.{$this->station},.App\\Events\\OrderItemStatusUpdated" => '$refresh',
        ];
    }

    public function setStation(string $station): void
    {
        $this->station = in_array($station, ['kitchen', 'bar'], true) ? $station : 'kitchen';
        unset($this->tickets);
    }

    /**
     * Live tickets for this station, grouped by round, oldest first.
     */
    #[Computed]
    public function tickets()
    {
        return OrderItem::query()
            ->where('station', $this->station)
            ->whereIn('status', [
                OrderItemStatus::Accepted->value,
                OrderItemStatus::Preparing->value,
                OrderItemStatus::Ready->value,
            ])
            ->with(['order.session.table'])
            ->orderBy('created_at')
            ->get()
            ->groupBy('order_id');
    }

    public function bump(int $itemId, UpdateOrderItemStatus $action): void
    {
        $item = OrderItem::findOrFail($itemId); // scoped find → own tenant

        $next = match ($item->status) {
            OrderItemStatus::Accepted => OrderItemStatus::Preparing,
            OrderItemStatus::Preparing => OrderItemStatus::Ready,
            OrderItemStatus::Ready => OrderItemStatus::Served,
            default => null,
        };

        if ($next !== null) {
            $action->handle($item, $next, auth()->user());
        }

        unset($this->tickets);
    }

    /**
     * Prep timer colour escalates toward the item's prep target.
     */
    public function timerClass(OrderItem $item): string
    {
        $minutes = now()->diffInMinutes($item->created_at, absolute: true);
        $target = $item->menuItem?->prep_minutes ?? 15;

        return match (true) {
            $minutes >= $target => 'text-error',
            $minutes >= $target * 0.66 => 'text-warning',
            default => 'text-success',
        };
    }
}; ?>

<div wire:poll.10s class="flex flex-col gap-4">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-xl">Kitchen Display</h2>
        <div class="join">
            <button wire:click="setStation('kitchen')" @class(['btn btn-sm join-item', 'btn-primary' => $station === 'kitchen'])>Kitchen</button>
            <button wire:click="setStation('bar')" @class(['btn btn-sm join-item', 'btn-primary' => $station === 'bar'])>Bar</button>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @forelse ($this->tickets as $orderId => $items)
            <div class="card bg-base-200" wire:key="ticket-{{ $orderId }}">
                <div class="card-body gap-3 p-4">
                    <div class="flex items-center justify-between">
                        <span class="font-display text-lg">{{ $items->first()->order->session->table->name }}</span>
                        <span class="font-mono text-sm {{ $this->timerClass($items->first()) }}">
                            {{ (int) now()->diffInMinutes($items->first()->created_at, absolute: true) }}m
                        </span>
                    </div>

                    <div class="flex flex-col gap-2">
                        @foreach ($items as $item)
                            <div class="flex items-center justify-between gap-2" wire:key="kitem-{{ $item->id }}">
                                <div class="min-w-0">
                                    <div class="font-medium">{{ $item->qty }}× {{ $item->item_name_snapshot }}</div>
                                    @if ($item->notes)
                                        <div class="text-xs italic text-warning">{{ $item->notes }}</div>
                                    @endif
                                    <span class="badge badge-xs capitalize">{{ $item->status->value }}</span>
                                </div>
                                <button wire:click="bump({{ $item->id }})" class="btn btn-primary btn-sm">
                                    @switch($item->status)
                                        @case(\App\Enums\OrderItemStatus::Accepted) Start @break
                                        @case(\App\Enums\OrderItemStatus::Preparing) Ready @break
                                        @default Serve
                                    @endswitch
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">No tickets for {{ $station }}.</div>
        @endforelse
    </div>
</div>
