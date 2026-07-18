<?php

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /**
     * Guard the whole console — only a super admin may operate it.
     */
    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin') === true, 403);
    }

    #[Computed]
    public function tenants()
    {
        return Restaurant::with('plan', 'subscription')
            ->withCount('users', 'outlets')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function plans()
    {
        return Plan::where('is_active', true)->orderBy('price_monthly')->get();
    }

    /**
     * @return array{tenants: int, active: int, mrr: int, churned: int}
     */
    #[Computed]
    public function stats(): array
    {
        $restaurants = $this->tenants;

        $mrr = $restaurants
            ->filter(fn (Restaurant $r) => $r->subscription?->status === SubscriptionStatus::Active)
            ->sum(fn (Restaurant $r) => (int) ($r->plan?->price_monthly ?? 0));

        return [
            'tenants' => $restaurants->count(),
            'active' => $restaurants->where('is_active', true)->count(),
            'mrr' => (int) $mrr,
            'churned' => $restaurants
                ->filter(fn (Restaurant $r) => $r->subscription?->status === SubscriptionStatus::Canceled)
                ->count(),
        ];
    }

    public function overridePlan(int $restaurantId, int $planId): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin') === true, 403);

        Restaurant::findOrFail($restaurantId)->update(['plan_id' => $planId]);
        unset($this->tenants);
    }

    public function toggleActive(int $restaurantId): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin') === true, 403);

        $restaurant = Restaurant::findOrFail($restaurantId);
        $restaurant->update(['is_active' => ! $restaurant->is_active]);
        unset($this->tenants);
    }
}; ?>

<div class="flex flex-col gap-6">
    {{-- MRR / churn stats --}}
    <div class="stats stats-vertical w-full shadow sm:stats-horizontal">
        <div class="stat">
            <div class="stat-title">Tenants</div>
            <div class="stat-value text-primary">{{ $this->stats['tenants'] }}</div>
            <div class="stat-desc">{{ $this->stats['active'] }} active</div>
        </div>
        <div class="stat">
            <div class="stat-title">MRR</div>
            <div class="stat-value text-primary">₹{{ number_format($this->stats['mrr'] / 100) }}</div>
            <div class="stat-desc">active subscriptions</div>
        </div>
        <div class="stat">
            <div class="stat-title">Churned</div>
            <div class="stat-value">{{ $this->stats['churned'] }}</div>
            <div class="stat-desc">canceled</div>
        </div>
    </div>

    {{-- Tenant list --}}
    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr><th>Restaurant</th><th>Plan</th><th>Subscription</th><th>Staff</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($this->tenants as $tenant)
                    <tr wire:key="tenant-{{ $tenant->id }}">
                        <td>
                            <div class="font-medium">{{ $tenant->name }}</div>
                            <div class="font-mono text-xs opacity-50">{{ $tenant->slug }}</div>
                        </td>
                        <td>
                            <select wire:change="overridePlan({{ $tenant->id }}, $event.target.value)" class="select select-bordered select-xs">
                                @foreach ($this->plans as $plan)
                                    <option value="{{ $plan->id }}" @selected($tenant->plan_id === $plan->id)>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            @if ($tenant->subscription)
                                <span class="badge badge-sm capitalize">{{ str_replace('_', ' ', $tenant->subscription->status->value) }}</span>
                            @else
                                <span class="badge badge-ghost badge-sm">free</span>
                            @endif
                        </td>
                        <td>{{ $tenant->users_count }}</td>
                        <td>
                            <span @class(['badge badge-sm', 'badge-success' => $tenant->is_active, 'badge-error' => ! $tenant->is_active])>
                                {{ $tenant->is_active ? 'Active' : 'Suspended' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <button wire:click="toggleActive({{ $tenant->id }})" class="btn btn-ghost btn-xs">
                                    {{ $tenant->is_active ? 'Suspend' : 'Restore' }}
                                </button>
                                @php($owner = $tenant->ownerUser())
                                @if ($owner)
                                    <form method="POST" action="{{ route('impersonate.start', $owner) }}">
                                        @csrf
                                        <button class="btn btn-outline btn-xs">Impersonate</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center opacity-60">No tenants.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
