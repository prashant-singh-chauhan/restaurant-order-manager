<?php

use App\Enums\OrderItemStatus;
use App\Events\MenuAvailabilityChanged;
use App\Events\OrderItemStatusUpdated;
use App\Actions\UpdateOrderItemStatus;
use App\Models\OrderItem;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $station = 'kitchen';

    public bool $overdueOnly = false;

    /** Statuses that are "on the line" (not yet served / voided). */
    private const ACTIVE = [
        OrderItemStatus::Accepted->value,
        OrderItemStatus::Preparing->value,
        OrderItemStatus::Ready->value,
    ];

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
        unset($this->tickets, $this->allDay, $this->recentlyServed);
    }

    /**
     * Live tickets for this station, grouped by round, oldest first.
     */
    #[Computed]
    public function tickets()
    {
        return OrderItem::query()
            ->where('station', $this->station)
            ->whereIn('status', self::ACTIVE)
            ->with(['order.session.table', 'menuItem'])
            ->orderBy('created_at')
            ->get()
            ->groupBy('order_id')
            ->when($this->overdueOnly, fn ($groups) => $groups->filter(fn ($items) => $this->isOverdue($items->first())));
    }

    /**
     * "All-day" counts: total quantity of each dish still to make at this station.
     */
    #[Computed]
    public function allDay()
    {
        return OrderItem::query()
            ->where('station', $this->station)
            ->whereIn('status', self::ACTIVE)
            ->selectRaw('item_name_snapshot, SUM(qty) as qty')
            ->groupBy('item_name_snapshot')
            ->orderByDesc('qty')
            ->get();
    }

    /**
     * Just-served items (last 10 min) — the recall shelf for accidental bumps.
     */
    #[Computed]
    public function recentlyServed()
    {
        return OrderItem::query()
            ->where('station', $this->station)
            ->where('status', OrderItemStatus::Served->value)
            ->where('served_at', '>=', now()->subMinutes(10))
            ->with('order.session.table')
            ->latest('served_at')
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function overdueCount(): int
    {
        return OrderItem::query()
            ->where('station', $this->station)
            ->whereIn('status', self::ACTIVE)
            ->with('menuItem')
            ->get()
            ->groupBy('order_id')
            ->filter(fn ($items) => $this->isOverdue($items->first()))
            ->count();
    }

    /**
     * Advance one item along its prep lifecycle.
     */
    public function bump(int $itemId, UpdateOrderItemStatus $action): void
    {
        $item = OrderItem::findOrFail($itemId);
        $next = $this->nextStatus($item->status);

        if ($next !== null) {
            $action->handle($item, $next, auth()->user());
        }

        $this->forgetLists();
    }

    /**
     * Advance every active item on a ticket one step — a whole-ticket bump.
     */
    public function bumpOrder(int $orderId, UpdateOrderItemStatus $action): void
    {
        $items = OrderItem::where('order_id', $orderId)
            ->where('station', $this->station)
            ->whereIn('status', self::ACTIVE)
            ->get();

        foreach ($items as $item) {
            $next = $this->nextStatus($item->status);

            if ($next !== null) {
                $action->handle($item, $next, auth()->user());
            }
        }

        $this->forgetLists();
    }

    /**
     * Step an item back one state — undo an accidental bump. This is a correction,
     * so it bypasses the forward-only transition guard; it re-broadcasts.
     */
    public function recall(int $itemId): void
    {
        $item = OrderItem::findOrFail($itemId);

        [$previous, $clear] = match ($item->status) {
            OrderItemStatus::Served => [OrderItemStatus::Ready, ['served_at' => null]],
            OrderItemStatus::Ready => [OrderItemStatus::Preparing, ['ready_at' => null]],
            OrderItemStatus::Preparing => [OrderItemStatus::Accepted, []],
            default => [null, []],
        };

        if ($previous !== null) {
            $item->update(['status' => $previous] + $clear);
            OrderItemStatusUpdated::dispatch($item);
        }

        $this->forgetLists();
    }

    /**
     * "86" a dish — mark it sold out from the line. Greys it on the live guest
     * menu at once (MenuAvailabilityChanged).
     */
    public function eightySix(int $itemId): void
    {
        $item = OrderItem::with('menuItem')->findOrFail($itemId);
        $menuItem = $item->menuItem;

        if ($menuItem !== null && $menuItem->is_available) {
            $menuItem->update(['is_available' => false]);
            MenuAvailabilityChanged::dispatch($menuItem);
        }
    }

    public function toggleOverdue(): void
    {
        $this->overdueOnly = ! $this->overdueOnly;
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

    private function isOverdue(OrderItem $item): bool
    {
        $target = $item->menuItem?->prep_minutes ?? 15;

        return now()->diffInMinutes($item->created_at, absolute: true) >= $target;
    }

    private function nextStatus(OrderItemStatus $status): ?OrderItemStatus
    {
        return match ($status) {
            OrderItemStatus::Accepted => OrderItemStatus::Preparing,
            OrderItemStatus::Preparing => OrderItemStatus::Ready,
            OrderItemStatus::Ready => OrderItemStatus::Served,
            default => null,
        };
    }

    private function forgetLists(): void
    {
        unset($this->tickets, $this->allDay, $this->recentlyServed, $this->overdueCount);
    }
}; ?>

<div wire:poll.10s x-data="kdsBoard()" x-ref="root" class="flex flex-col gap-4">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-3">
            <h2 class="font-display text-xl">Kitchen Display</h2>
            {{-- Connection indicator --}}
            <span class="flex items-center gap-1 text-xs" x-bind:class="live ? 'text-success' : 'text-warning'">
                <span class="inline-block size-2 rounded-full" x-bind:class="live ? 'bg-success animate-pulse' : 'bg-warning'"></span>
                <span x-text="live ? 'Live' : 'Polling'"></span>
            </span>
        </div>

        <div class="flex items-center gap-2">
            @if ($this->overdueCount > 0)
                <button wire:click="toggleOverdue" @class(['btn btn-sm', 'btn-error' => $overdueOnly, 'btn-outline btn-error' => ! $overdueOnly])>
                    {{ $this->overdueCount }} overdue
                </button>
            @endif
            <div class="join">
                <button wire:click="setStation('kitchen')" @class(['btn btn-sm join-item', 'btn-primary' => $station === 'kitchen'])>Kitchen</button>
                <button wire:click="setStation('bar')" @class(['btn btn-sm join-item', 'btn-primary' => $station === 'bar'])>Bar</button>
            </div>
            <button type="button" x-show="!enabled" x-on:click="enableSound()" class="btn btn-ghost btn-sm" title="Enable new-order sound">🔔</button>
            <button type="button" x-on:click="toggleFullscreen()" class="btn btn-ghost btn-sm" title="Fullscreen">⛶</button>
        </div>
    </div>

    {{-- All-day totals --}}
    @if ($this->allDay->isNotEmpty())
        <div class="flex flex-wrap gap-2 rounded-box bg-base-200 p-3">
            <span class="text-xs font-medium uppercase tracking-wider opacity-50">All day</span>
            @foreach ($this->allDay as $line)
                <span class="badge badge-lg" wire:key="ad-{{ $line->item_name_snapshot }}">
                    <span class="font-semibold text-primary">{{ $line->qty }}×</span>&nbsp;{{ $line->item_name_snapshot }}
                </span>
            @endforeach
        </div>
    @endif

    {{-- Tickets --}}
    <div x-ref="grid" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @forelse ($this->tickets as $orderId => $items)
            @php($first = $items->first())
            <div class="kds-ticket card bg-base-200 ring-1 ring-white/5" wire:key="ticket-{{ $orderId }}" x-transition>
                <div class="card-body gap-3 p-4">
                    <div class="flex items-center justify-between">
                        <span class="font-display text-lg">{{ $first->order->session->table->name }}</span>
                        <span class="font-mono text-sm {{ $this->timerClass($first) }}">
                            {{ (int) now()->diffInMinutes($first->created_at, absolute: true) }}m
                        </span>
                    </div>

                    <div class="flex flex-col gap-2">
                        @foreach ($items as $item)
                            <div class="rounded-box bg-base-300/40 p-2" wire:key="kitem-{{ $item->id }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-medium">{{ $item->qty }}× {{ $item->item_name_snapshot }}</div>
                                        @if ($item->notes)
                                            <div class="text-xs italic text-warning">{{ $item->notes }}</div>
                                        @endif
                                        @if (! empty($item->menuItem?->allergens))
                                            <div class="mt-0.5 flex flex-wrap gap-1">
                                                @foreach ($item->menuItem->allergens as $allergen)
                                                    <span class="badge badge-error badge-xs">⚠ {{ $allergen }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                        <span class="badge badge-ghost badge-xs mt-1 capitalize">{{ $item->status->value }}</span>
                                    </div>
                                    <div class="flex shrink-0 flex-col items-end gap-1">
                                        <button wire:click="bump({{ $item->id }})" class="btn btn-primary btn-xs">
                                            @switch($item->status)
                                                @case(OrderItemStatus::Accepted) Start @break
                                                @case(OrderItemStatus::Preparing) Ready @break
                                                @default Serve
                                            @endswitch
                                        </button>
                                        <div class="flex gap-1">
                                            @if ($item->status !== OrderItemStatus::Accepted)
                                                <button wire:click="recall({{ $item->id }})" class="btn btn-ghost btn-xs" title="Undo">↩</button>
                                            @endif
                                            <button wire:click="eightySix({{ $item->id }})" class="btn btn-ghost btn-xs text-error" title="Mark sold out">86</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <button wire:click="bumpOrder({{ $orderId }})" class="btn btn-outline btn-primary btn-sm btn-block">Bump ticket</button>
                </div>
            </div>
        @empty
            <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">
                No {{ $overdueOnly ? 'overdue ' : '' }}tickets for {{ $station }}.
            </div>
        @endforelse
    </div>

    {{-- Recall shelf --}}
    @if ($this->recentlyServed->isNotEmpty())
        <div class="rounded-box bg-base-200 p-3">
            <div class="mb-2 text-xs font-medium uppercase tracking-wider opacity-50">Just served — tap to recall</div>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->recentlyServed as $item)
                    <button wire:click="recall({{ $item->id }})" class="btn btn-ghost btn-xs" wire:key="served-{{ $item->id }}">
                        ↩ {{ $item->order->session->table->name }} · {{ $item->qty }}× {{ $item->item_name_snapshot }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
    function kdsBoard() {
        return {
            enabled: false,
            live: false,
            count: 0,
            ctx: null,

            init() {
                this.count = this.$refs.grid.querySelectorAll('.kds-ticket').length;

                // Chime + flash when the number of tickets grows.
                new MutationObserver(() => {
                    const n = this.$refs.grid.querySelectorAll('.kds-ticket').length;
                    if (this.enabled && n > this.count) {
                        this.ping();
                        this.flash();
                    }
                    this.count = n;
                }).observe(this.$refs.grid, { childList: true });

                // Reflect the realtime socket state (falls back to the 10s poll).
                setInterval(() => {
                    this.live = window.Echo?.connector?.pusher?.connection?.state === 'connected';
                }, 2000);
            },

            enableSound() {
                this.ctx = new (window.AudioContext || window.webkitAudioContext)();
                this.enabled = true;
                this.ping(); // a confirming beep also unlocks audio on this gesture
            },

            ping() {
                if (!this.ctx) return;
                const o = this.ctx.createOscillator();
                const g = this.ctx.createGain();
                o.connect(g);
                g.connect(this.ctx.destination);
                o.frequency.value = 880;
                g.gain.setValueAtTime(0.15, this.ctx.currentTime);
                g.gain.exponentialRampToValueAtTime(0.001, this.ctx.currentTime + 0.4);
                o.start();
                o.stop(this.ctx.currentTime + 0.4);
            },

            flash() {
                const g = this.$refs.grid;
                g.classList.add('ring-2', 'ring-primary', 'rounded-box');
                setTimeout(() => g.classList.remove('ring-2', 'ring-primary', 'rounded-box'), 700);
            },

            toggleFullscreen() {
                if (document.fullscreenElement) {
                    document.exitFullscreen();
                } else {
                    this.$refs.root.requestFullscreen?.();
                }
            },
        };
    }
</script>
