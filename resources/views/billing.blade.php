@php($subscription = $restaurant?->subscription)
@php($status = $subscription?->status)

<x-layouts.staff title="Billing" heading="Billing & Plan">
    <x-slot:nav>
        @include('partials.staff-nav')
    </x-slot:nav>

    <div class="flex flex-col gap-6">
        @if ($status && ! $status->isOperational())
            <div @class([
                'alert',
                'alert-warning' => $status === App\Enums\SubscriptionStatus::PastDue,
                'alert-error' => $status === App\Enums\SubscriptionStatus::Canceled,
            ])>
                <span>
                    @if ($status === App\Enums\SubscriptionStatus::PastDue)
                        Your payment is past due — the account is locked until billing is updated.
                    @else
                        Your subscription is canceled — the account is read-only. Resubscribe to reopen it.
                    @endif
                </span>
            </div>
        @endif

        {{-- Current plan --}}
        <div class="card bg-base-200">
            <div class="card-body">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs uppercase tracking-wider opacity-50">Current plan</div>
                        <div class="font-display text-2xl">{{ $restaurant?->plan?->name ?? 'No plan' }}</div>
                    </div>
                    @if ($status)
                        <span @class([
                            'badge',
                            'badge-success' => $status->isOperational(),
                            'badge-warning' => $status === App\Enums\SubscriptionStatus::PastDue,
                            'badge-error' => $status === App\Enums\SubscriptionStatus::Canceled,
                        ])>{{ str_replace('_', ' ', $status->value) }}</span>
                    @else
                        <span class="badge badge-ghost">Free</span>
                    @endif
                </div>
                @if ($subscription?->current_period_end)
                    <div class="mt-2 text-sm opacity-60">Renews {{ $subscription->current_period_end->format('d M Y') }}</div>
                @endif
            </div>
        </div>

        {{-- Plan grid --}}
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($plans as $plan)
                <div @class([
                    'card ring-1',
                    'ring-primary' => $restaurant?->plan_id === $plan->id,
                    'ring-white/10' => $restaurant?->plan_id !== $plan->id,
                    'bg-base-200',
                ])>
                    <div class="card-body">
                        <div class="flex items-center justify-between">
                            <h3 class="font-display text-lg">{{ $plan->name }}</h3>
                            @if ($plan->slug === 'pro')<span class="badge badge-primary badge-sm">Popular</span>@endif
                        </div>
                        <div class="text-2xl font-semibold">
                            ₹{{ number_format($plan->price_monthly / 100) }}<span class="text-sm opacity-50">/mo</span>
                        </div>
                        <ul class="mt-2 space-y-1 text-sm opacity-70">
                            <li>{{ $plan->limits['tables'] ?? '∞' }} tables</li>
                            <li>{{ $plan->limits['outlets'] ?? '∞' }} outlets</li>
                            <li>{{ $plan->limits['staff'] ?? '∞' }} staff</li>
                            @if (($plan->features['kds'] ?? false))<li>Kitchen display</li>@endif
                            @if (($plan->features['ai'] ?? false))<li>AI menu tools</li>@endif
                        </ul>
                        @if ($restaurant?->plan_id === $plan->id)
                            <button class="btn btn-sm btn-disabled mt-3">Current plan</button>
                        @else
                            @role('owner')
                                <button class="btn btn-primary btn-sm mt-3" disabled title="Online checkout coming soon">Upgrade</button>
                            @endrole
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-center text-sm opacity-40">Online checkout arrives with the Stripe integration. To change plans now, contact support.</p>
    </div>
</x-layouts.staff>
