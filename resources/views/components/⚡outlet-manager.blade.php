<?php

use App\Exceptions\PlanLimitException;
use App\Models\Outlet;
use App\Services\PlanGate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    #[Validate('required|string|max:120')]
    public string $name = '';

    #[Validate('nullable|string|max:255')]
    public string $address = '';

    #[Computed]
    public function outlets()
    {
        return Outlet::orderBy('sort_order')->orderBy('name')->withCount('users')->get();
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'address');
        $this->showForm = true;
    }

    public function edit(int $outletId): void
    {
        $outlet = Outlet::findOrFail($outletId); // tenant-scoped
        $this->editingId = $outlet->id;
        $this->name = $outlet->name;
        $this->address = (string) $outlet->address;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate();

        if ($this->editingId !== null) {
            Outlet::findOrFail($this->editingId)->update([
                'name' => $this->name,
                'address' => $this->address ?: null,
            ]);
        } else {
            try {
                app(PlanGate::class)->ensureWithinLimit(auth()->user()->restaurant, 'outlets');
            } catch (PlanLimitException $e) {
                $this->addError('name', $e->getMessage());

                return;
            }

            Outlet::create([
                'name' => $this->name,
                'address' => $this->address ?: null,
                'is_active' => true,
            ]);
        }

        $this->reset('showForm', 'editingId', 'name', 'address');
        unset($this->outlets);
    }

    public function toggle(int $outletId): void
    {
        $outlet = Outlet::findOrFail($outletId);
        $outlet->update(['is_active' => ! $outlet->is_active]);
        unset($this->outlets);
    }
}; ?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-xl">Outlets</h2>
        <button wire:click="create" class="btn btn-primary btn-sm">New outlet</button>
    </div>

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr><th>Name</th><th>Address</th><th>Staff</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($this->outlets as $outlet)
                    <tr wire:key="outlet-{{ $outlet->id }}">
                        <td class="font-medium">{{ $outlet->name }}</td>
                        <td class="text-sm opacity-70">{{ $outlet->address ?: '—' }}</td>
                        <td>{{ $outlet->users_count }}</td>
                        <td>
                            <span @class(['badge badge-sm', 'badge-success' => $outlet->is_active, 'badge-error' => ! $outlet->is_active])>
                                {{ $outlet->is_active ? 'Active' : 'Off' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <button wire:click="edit({{ $outlet->id }})" class="btn btn-ghost btn-xs">Edit</button>
                            <button wire:click="toggle({{ $outlet->id }})" class="btn btn-ghost btn-xs">
                                {{ $outlet->is_active ? 'Disable' : 'Enable' }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center opacity-60">No outlets yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-display text-lg">{{ $editingId ? 'Edit outlet' : 'New outlet' }}</h3>

                <label class="mt-4 block">
                    <span class="mb-1 block text-sm opacity-70">Name</span>
                    <input type="text" wire:model="name" class="input input-bordered w-full" placeholder="Main Outlet">
                    @error('name')<span class="text-xs text-error">{{ $message }}</span>@enderror
                </label>

                <label class="mt-3 block">
                    <span class="mb-1 block text-sm opacity-70">Address</span>
                    <textarea wire:model="address" rows="2" class="textarea textarea-bordered w-full"></textarea>
                    @error('address')<span class="text-xs text-error">{{ $message }}</span>@enderror
                </label>

                <div class="modal-action">
                    <button wire:click="save" class="btn btn-primary btn-sm">{{ $editingId ? 'Save' : 'Create' }}</button>
                    <button wire:click="$set('showForm', false)" class="btn btn-ghost btn-sm">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
