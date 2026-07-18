<?php

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Review;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /**
     * Refresh instantly on any floor activity (order placed, bill requested,
     * service call, payment, item sold out); wire:poll is the safety net if the
     * socket drops.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $r = auth()->user()->restaurant_id;

        return [
            "echo-private:restaurant.{$r}.reception,.App\\Events\\OrderRoundPlaced" => '$refresh',
            "echo-private:restaurant.{$r}.reception,.App\\Events\\BillRequested" => '$refresh',
            "echo-private:restaurant.{$r}.reception,.App\\Events\\ServiceRequested" => '$refresh',
            "echo-private:restaurant.{$r}.reception,.App\\Events\\PaymentSucceeded" => '$refresh',
            "echo:restaurant.{$r}.menu,.App\\Events\\MenuAvailabilityChanged" => '$refresh',
        ];
    }

    /**
     * Open tabs right now, with their live totals — the floor at a glance.
     */
    #[Computed]
    public function openSessions()
    {
        return TableSession::query()
            ->whereIn('status', [SessionStatus::Open->value, SessionStatus::BillRequested->value])
            ->with(['table', 'orders' => fn ($q) => $q->orderByDesc('round_no'), 'orders.items'])
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        $today = now()->startOfDay();
        $paidToday = Invoice::where('status', InvoiceStatus::Paid->value)->where('paid_at', '>=', $today);

        $floorValue = $this->openSessions->reduce(
            fn (string $carry, TableSession $s) => bcadd($carry, $s->computeTotals()['total'], 2),
            '0',
        );

        return [
            'sales_today' => number_format((float) (clone $paidToday)->sum('total'), 2),
            'bills_today' => (clone $paidToday)->count(),
            'orders_today' => Order::where('created_at', '>=', $today)->where('status', '!=', OrderStatus::Rejected->value)->count(),
            'pending_orders' => Order::where('status', OrderStatus::Placed->value)->count(),
            'open_tables' => $this->openSessions->count(),
            'total_tables' => Table::count(),
            'floor_value' => number_format((float) $floorValue, 2),
            'menu_available' => MenuItem::where('is_available', true)->count(),
            'menu_total' => MenuItem::count(),
            'staff' => User::count(),
            'avg_rating' => number_format((float) (Review::avg('rating') ?? 0), 1),
        ];
    }

    private function ring(TableSession $session): string
    {
        return match ($session->status) {
            SessionStatus::BillRequested => 'ring-primary',
            default => $session->orders->contains(fn ($o) => $o->status === OrderStatus::Placed)
                ? 'ring-warning'
                : 'ring-success',
        };
    }

    public function ringClass(TableSession $session): string
    {
        return $this->ring($session);
    }
}; ?>

<div wire:poll.15s class="flex flex-col gap-6">
    {{-- Headline stats --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Sales today</div>
            <div class="stat-value text-primary">₹{{ $this->stats['sales_today'] }}</div>
            <div class="stat-desc">{{ $this->stats['bills_today'] }} bills settled</div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">On the floor now</div>
            <div class="stat-value text-primary">₹{{ $this->stats['floor_value'] }}</div>
            <div class="stat-desc">{{ $this->stats['open_tables'] }} / {{ $this->stats['total_tables'] }} tables open</div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Orders today</div>
            <div class="stat-value">{{ $this->stats['orders_today'] }}</div>
            <div class="stat-desc {{ $this->stats['pending_orders'] > 0 ? 'text-warning' : '' }}">
                {{ $this->stats['pending_orders'] }} awaiting acceptance
            </div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Menu live</div>
            <div class="stat-value">{{ $this->stats['menu_available'] }}<span class="text-base opacity-40">/{{ $this->stats['menu_total'] }}</span></div>
            <div class="stat-desc">★ {{ $this->stats['avg_rating'] }} · {{ $this->stats['staff'] }} staff</div>
        </div>
    </div>

    {{-- Live floor --}}
    <div>
        <div class="mb-3 flex items-center justify-between">
            <h2 class="font-display text-lg">Live floor</h2>
            <span class="flex items-center gap-2 text-xs opacity-50">
                <span class="inline-block size-2 animate-pulse rounded-full bg-success"></span> realtime
            </span>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @forelse ($this->openSessions as $session)
                <div class="card bg-base-200 ring-2 {{ $this->ringClass($session) }}" wire:key="sess-{{ $session->id }}">
                    <div class="card-body gap-2 p-4">
                        <div class="flex items-center justify-between">
                            <span class="font-display text-lg">{{ $session->table->name }}</span>
                            @if ($session->status === SessionStatus::BillRequested)
                                <span class="badge badge-primary badge-sm">🧾 Bill</span>
                            @else
                                <span class="badge badge-ghost badge-sm">{{ $session->orders->count() }} rounds</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between border-t border-white/5 pt-2">
                            <span class="text-xs opacity-60">Total</span>
                            <span class="font-medium text-primary">₹{{ $session->computeTotals()['total'] }}</span>
                        </div>
                    </div>
                </div>
            @empty
                <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">No tables occupied right now.</div>
            @endforelse
        </div>
    </div>
</div>
