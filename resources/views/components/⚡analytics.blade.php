<?php

use App\Services\AnalyticsService;
use Carbon\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->from = now()->subDays(30)->toDateString();
        $this->to = now()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function data(): array
    {
        return app(AnalyticsService::class)->for(
            auth()->user()->restaurant,
            Carbon::parse($this->from)->startOfDay(),
            Carbon::parse($this->to)->endOfDay(),
        );
    }
}; ?>

<div class="flex flex-col gap-6">
    {{-- Range --}}
    <div class="flex flex-wrap items-end gap-3">
        <label class="flex flex-col gap-1">
            <span class="text-xs opacity-60">From</span>
            <input type="date" wire:model.live="from" class="input input-bordered input-sm">
        </label>
        <label class="flex flex-col gap-1">
            <span class="text-xs opacity-60">To</span>
            <input type="date" wire:model.live="to" class="input input-bordered input-sm">
        </label>
    </div>

    {{-- Headline stats --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Revenue</div>
            <div class="stat-value text-primary">₹{{ $this->data['revenue'] }}</div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Bills</div>
            <div class="stat-value">{{ $this->data['bills'] }}</div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Avg. order value</div>
            <div class="stat-value text-primary">₹{{ $this->data['aov'] }}</div>
        </div>
        <div class="stat rounded-box bg-base-200">
            <div class="stat-title">Table turnover</div>
            <div class="stat-value">{{ $this->data['turnover'] }}×</div>
        </div>
    </div>

    {{-- Peak-hour shape --}}
    <div class="rounded-box bg-base-200 p-4">
        <h3 class="mb-3 font-display text-lg">Peak hours</h3>
        @php($peak = $this->data['peak_hours'])
        @php($max = max(1, max($peak)))
        <div class="flex items-end gap-1" style="height: 8rem;">
            @foreach ($peak as $hour => $count)
                <div class="tooltip flex flex-1 flex-col items-center justify-end" data-tip="{{ sprintf('%02d:00 — %d', $hour, $count) }}">
                    <div class="w-full rounded-t bg-primary/70" style="height: {{ $count > 0 ? max(4, (int) ($count / $max * 110)) : 0 }}px"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-[10px] opacity-40">
            <span>12a</span><span>6a</span><span>12p</span><span>6p</span><span>11p</span>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Top dishes --}}
        <div class="rounded-box bg-base-200 p-4">
            <h3 class="mb-3 font-display text-lg">Top dishes</h3>
            @forelse ($this->data['top_dishes'] as $dish)
                <div class="flex items-center justify-between py-1 text-sm" wire:key="top-{{ $loop->index }}">
                    <span>{{ $dish->name }}</span>
                    <span class="font-semibold text-primary">{{ $dish->qty }}</span>
                </div>
            @empty
                <p class="py-4 text-center text-sm opacity-50">No sales in this range.</p>
            @endforelse
        </div>

        {{-- Dead dishes --}}
        <div class="rounded-box bg-base-200 p-4">
            <h3 class="mb-3 font-display text-lg">Not selling</h3>
            @forelse ($this->data['dead_dishes'] as $dish)
                <div class="py-1 text-sm opacity-70" wire:key="dead-{{ $dish->id }}">{{ $dish->translate('name') }}</div>
            @empty
                <p class="py-4 text-center text-sm opacity-50">Everything's moving 🎉</p>
            @endforelse
        </div>
    </div>
</div>
