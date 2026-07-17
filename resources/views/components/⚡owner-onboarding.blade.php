<?php

use Livewire\Component;

new class extends Component
{
    public int $step = 1;

    // Step 1 — profile
    public string $name = '';

    public ?string $gstin = null;

    public string $currency = 'INR';

    public string $timezone = 'Asia/Kolkata';

    public string $defaultLocale = 'en';

    public string $serviceChargePct = '0';

    // Step 2 — first outlet
    public string $outletName = '';

    public ?string $address = null;

    // Step 3 — opening hours (day => [open, close])
    /** @var array<string, array{0: string, 1: string}> */
    public array $hours = [];

    /** @var array<string, string> */
    public array $days = [
        'mon' => 'Monday',
        'tue' => 'Tuesday',
        'wed' => 'Wednesday',
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
        'sun' => 'Sunday',
    ];

    public function mount(): void
    {
        $restaurant = auth()->user()->restaurant;

        $this->name = $restaurant->name;
        $this->gstin = $restaurant->gstin;
        $this->currency = $restaurant->currency;
        $this->timezone = $restaurant->timezone;
        $this->defaultLocale = $restaurant->default_locale;
        $this->serviceChargePct = (string) $restaurant->service_charge_pct;

        $outlet = $restaurant->outlets()->first();
        $this->outletName = $outlet->name ?? '';
        $this->address = $outlet->address ?? null;

        $this->hours = $outlet?->hours ?? collect($this->days)
            ->mapWithKeys(fn ($label, $day) => [$day => ['09:00', '23:00']])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesForStep(int $step): array
    {
        return match ($step) {
            1 => [
                'name' => ['required', 'string', 'max:255'],
                'gstin' => ['nullable', 'string', 'size:15'],
                'currency' => ['required', 'string', 'size:3'],
                'timezone' => ['required', 'timezone'],
                'defaultLocale' => ['required', 'string', 'max:5'],
                'serviceChargePct' => ['required', 'numeric', 'min:0', 'max:100'],
            ],
            2 => [
                'outletName' => ['required', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:255'],
            ],
            3 => [
                'hours' => ['array'],
                'hours.*' => ['array:0,1'],
            ],
            default => [],
        };
    }

    public function next(): void
    {
        $this->validate($this->rulesForStep($this->step));
        $this->step = min(3, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function finish(): void
    {
        $this->validate(
            $this->rulesForStep(1) + $this->rulesForStep(2) + $this->rulesForStep(3)
        );

        $restaurant = auth()->user()->restaurant;

        $restaurant->update([
            'name' => $this->name,
            'gstin' => $this->gstin,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'default_locale' => $this->defaultLocale,
            'service_charge_pct' => $this->serviceChargePct,
            'settings' => array_merge($restaurant->settings ?? [], [
                'onboarding_completed_at' => now()->toIso8601String(),
            ]),
        ]);

        $restaurant->outlets()->updateOrCreate(
            ['name' => $this->outletName],
            ['address' => $this->address, 'hours' => $this->hours],
        );

        session()->flash('status', 'Your restaurant is set up.');

        $this->redirectRoute('dashboard.owner', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <ul class="steps w-full">
        <li @class(['step', 'step-primary' => $step >= 1])>Profile</li>
        <li @class(['step', 'step-primary' => $step >= 2])>Outlet</li>
        <li @class(['step', 'step-primary' => $step >= 3])>Hours</li>
    </ul>

    <div class="card mt-6 bg-base-200">
        <div class="card-body gap-4">
            @if ($step === 1)
                <h2 class="card-title text-base">Restaurant profile</h2>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Restaurant name</span>
                    <input type="text" wire:model="name" class="input w-full">
                    @error('name') <span class="text-sm text-error">{{ $message }}</span> @enderror
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">GSTIN <span class="opacity-60">(optional)</span></span>
                    <input type="text" wire:model="gstin" maxlength="15" class="input w-full">
                    @error('gstin') <span class="text-sm text-error">{{ $message }}</span> @enderror
                </label>

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">Currency</span>
                        <input type="text" wire:model="currency" maxlength="3" class="input w-full">
                        @error('currency') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>

                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">Service charge %</span>
                        <input type="number" step="0.01" min="0" max="100" wire:model="serviceChargePct" class="input w-full">
                        @error('serviceChargePct') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>

                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">Timezone</span>
                        <input type="text" wire:model="timezone" class="input w-full">
                        @error('timezone') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>

                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">Default language</span>
                        <input type="text" wire:model="defaultLocale" maxlength="5" class="input w-full">
                        @error('defaultLocale') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>
                </div>
            @elseif ($step === 2)
                <h2 class="card-title text-base">Your first outlet</h2>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Outlet name</span>
                    <input type="text" wire:model="outletName" class="input w-full">
                    @error('outletName') <span class="text-sm text-error">{{ $message }}</span> @enderror
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Address <span class="opacity-60">(optional)</span></span>
                    <input type="text" wire:model="address" class="input w-full">
                    @error('address') <span class="text-sm text-error">{{ $message }}</span> @enderror
                </label>
            @else
                <h2 class="card-title text-base">Opening hours</h2>

                <div class="flex flex-col gap-2">
                    @foreach ($days as $day => $label)
                        <div class="flex items-center gap-2" wire:key="hours-{{ $day }}">
                            <span class="w-24 text-sm">{{ $label }}</span>
                            <input type="time" wire:model="hours.{{ $day }}.0" class="input input-sm">
                            <span class="opacity-60">–</span>
                            <input type="time" wire:model="hours.{{ $day }}.1" class="input input-sm">
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="mt-2 flex justify-between">
                <button wire:click="back" class="btn btn-ghost" @disabled($step === 1)>Back</button>

                @if ($step < 3)
                    <button wire:click="next" class="btn btn-primary">Next</button>
                @else
                    <button wire:click="finish" class="btn btn-primary">Finish setup</button>
                @endif
            </div>
        </div>
    </div>
</div>
