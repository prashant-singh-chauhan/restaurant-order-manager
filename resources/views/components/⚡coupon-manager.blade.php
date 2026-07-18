<?php

use App\Enums\CouponType;
use App\Models\Coupon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component
{
    public bool $showForm = false;

    #[Validate('required|string|max:32')]
    public string $code = '';

    #[Validate('required|in:percent,flat')]
    public string $type = 'percent';

    #[Validate('required|numeric|min:0')]
    public string $value = '';

    #[Validate('nullable|numeric|min:0')]
    public string $minOrder = '0';

    #[Validate('nullable|numeric|min:0')]
    public ?string $maxDiscount = null;

    #[Validate('nullable|integer|min:1')]
    public ?int $usageLimit = null;

    public bool $firstVisitOnly = false;

    #[Computed]
    public function coupons()
    {
        return Coupon::orderByDesc('created_at')->get();
    }

    public function save(): void
    {
        $this->validate();

        Coupon::create([
            'code' => mb_strtoupper(trim($this->code)),
            'type' => $this->type,
            'value' => $this->value,
            'min_order' => $this->minOrder ?: 0,
            'max_discount' => $this->type === CouponType::Percent->value ? ($this->maxDiscount ?: null) : null,
            'usage_limit' => $this->usageLimit,
            'first_visit_only' => $this->firstVisitOnly,
            'is_active' => true,
        ]);

        $this->reset('showForm', 'code', 'value', 'minOrder', 'maxDiscount', 'usageLimit', 'firstVisitOnly');
        $this->type = 'percent';
        unset($this->coupons);
    }

    public function toggle(int $couponId): void
    {
        $coupon = Coupon::findOrFail($couponId);
        $coupon->update(['is_active' => ! $coupon->is_active]);
        unset($this->coupons);
    }
}; ?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-xl">Coupons</h2>
        <button wire:click="$set('showForm', true)" class="btn btn-primary btn-sm">New coupon</button>
    </div>

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Code</th><th>Discount</th><th>Min order</th><th>Used</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->coupons as $coupon)
                    <tr wire:key="cpn-{{ $coupon->id }}">
                        <td class="font-mono font-medium">{{ $coupon->code }}</td>
                        <td>
                            {{ $coupon->type === App\Enums\CouponType::Percent ? $coupon->value.'%' : '₹'.$coupon->value }}
                            @if ($coupon->max_discount)<span class="text-xs opacity-50"> (max ₹{{ $coupon->max_discount }})</span>@endif
                            @if ($coupon->first_visit_only)<span class="badge badge-ghost badge-xs ml-1">1st visit</span>@endif
                        </td>
                        <td>₹{{ $coupon->min_order }}</td>
                        <td>{{ $coupon->used_count }}{{ $coupon->usage_limit ? '/'.$coupon->usage_limit : '' }}</td>
                        <td>
                            <span @class(['badge badge-sm', 'badge-success' => $coupon->is_active, 'badge-error' => ! $coupon->is_active])>
                                {{ $coupon->is_active ? 'Active' : 'Off' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <button wire:click="toggle({{ $coupon->id }})" class="btn btn-ghost btn-xs">
                                {{ $coupon->is_active ? 'Disable' : 'Enable' }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center opacity-60">No coupons yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create modal --}}
    @if ($showForm)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-display text-lg">New coupon</h3>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <label class="col-span-2 block">
                        <span class="mb-1 block text-sm opacity-70">Code</span>
                        <input type="text" wire:model="code" class="input input-bordered w-full uppercase" placeholder="WELCOME10">
                        @error('code')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Type</span>
                        <select wire:model.live="type" class="select select-bordered w-full">
                            <option value="percent">Percent %</option>
                            <option value="flat">Flat ₹</option>
                        </select>
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Value</span>
                        <input type="number" step="0.01" wire:model="value" class="input input-bordered w-full">
                        @error('value')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Min order ₹</span>
                        <input type="number" step="0.01" wire:model="minOrder" class="input input-bordered w-full">
                    </label>

                    @if ($type === 'percent')
                        <label class="block">
                            <span class="mb-1 block text-sm opacity-70">Max discount ₹</span>
                            <input type="number" step="0.01" wire:model="maxDiscount" class="input input-bordered w-full" placeholder="No cap">
                        </label>
                    @endif

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Usage limit</span>
                        <input type="number" wire:model="usageLimit" class="input input-bordered w-full" placeholder="Unlimited">
                    </label>

                    <label class="col-span-2 flex items-center gap-2">
                        <input type="checkbox" wire:model="firstVisitOnly" class="checkbox checkbox-primary checkbox-sm">
                        <span class="text-sm">First-time guests only</span>
                    </label>
                </div>

                <div class="modal-action">
                    <button wire:click="save" class="btn btn-primary btn-sm">Create</button>
                    <button wire:click="$set('showForm', false)" class="btn btn-ghost btn-sm">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
