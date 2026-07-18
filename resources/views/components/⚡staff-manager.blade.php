<?php

use App\Exceptions\PlanLimitException;
use App\Models\Outlet;
use App\Models\User;
use App\Services\PlanGate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /** Roles an owner may assign — never super-admin (platform-only). */
    private const ASSIGNABLE = ['owner', 'receptionist', 'waiter', 'kitchen'];

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'waiter';

    public string $password = '';

    public string $pin = '';

    public ?string $zone = null;

    public ?int $outletId = null;

    #[Computed]
    public function staff()
    {
        return User::with('outlet')->orderBy('name')->get();
    }

    #[Computed]
    public function outlets()
    {
        return Outlet::orderBy('name')->get();
    }

    /** @return array<string, string> */
    public function roleOptions(): array
    {
        return [
            'owner' => 'Owner',
            'receptionist' => 'Receptionist',
            'waiter' => 'Waiter',
            'kitchen' => 'Kitchen',
        ];
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'email', 'password', 'pin', 'zone', 'outletId');
        $this->role = 'waiter';
        $this->showForm = true;
    }

    public function edit(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->getRoleNames()->first() ?? 'waiter';
        $this->zone = $user->zone;
        $this->outletId = $user->outlet_id;
        $this->password = '';
        $this->pin = '';
        $this->showForm = true;
    }

    /**
     * Switching role changes which credential applies — drop the other so a stray
     * value (e.g. a PIN typed before switching to a password role) can't fail
     * validation or be saved.
     */
    public function updatedRole(): void
    {
        if ($this->usesPassword()) {
            $this->pin = '';
        } else {
            $this->password = '';
        }
    }

    private function usesPassword(): bool
    {
        return in_array($this->role, ['owner', 'receptionist'], true);
    }

    /**
     * Rules are built conditionally rather than with `nullable`: Livewire keeps
     * empty fields as "" (not null), so a `nullable` credential would still trip
     * `min`/`digits`. Here an optional credential is validated only when provided.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::in(self::ASSIGNABLE)],
            'zone' => ['nullable', 'string', 'max:32'],
            'outletId' => ['nullable', Rule::exists('outlets', 'id')->where('restaurant_id', auth()->user()->restaurant_id)],
        ];

        if ($this->usesPassword()) {
            // Password required for a new manager; on edit, only if changing it.
            if (! $this->editingId || filled($this->password)) {
                $rules['password'] = ['required', 'string', 'min:8'];
            }
        } else {
            // PIN required for a new PIN-login staffer; on edit, only if changing it.
            if (! $this->editingId || filled($this->pin)) {
                $rules['pin'] = ['required', 'digits:4', $this->uniquePinRule()];
            }
        }

        return $rules;
    }

    /**
     * A PIN must be unique within the restaurant — PIN login resolves a user by
     * it, so duplicates would be ambiguous. PINs are hashed, so uniqueness is
     * checked with Hash::check, not a DB unique index.
     */
    private function uniquePinRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $clash = User::withoutGlobalScopes()
                ->where('restaurant_id', auth()->user()->restaurant_id)
                ->when($this->editingId, fn ($query) => $query->whereKeyNot($this->editingId))
                ->whereNotNull('pin')
                ->get()
                ->contains(fn (User $user) => Hash::check($value, $user->pin));

            if ($clash) {
                $fail(__('That PIN is already used by another staff member.'));
            }
        };
    }

    public function save(): void
    {
        $this->outletId = $this->outletId ?: null; // "— None —" → null, never 0
        // Drop whichever credential this role doesn't use, so a stray value never
        // blocks the save or gets persisted.
        if ($this->usesPassword()) {
            $this->pin = '';
        } else {
            $this->password = '';
        }
        $this->validate();

        $attributes = [
            'name' => $this->name,
            'email' => $this->email,
            'zone' => $this->zone ?: null,
            'outlet_id' => $this->outletId,
        ];

        // Casts hash password/pin — only overwrite when a new value is supplied.
        if ($this->password !== '') {
            $attributes['password'] = $this->password;
        }
        if ($this->pin !== '') {
            $attributes['pin'] = $this->pin;
        }

        if ($this->editingId !== null) {
            $user = User::findOrFail($this->editingId);
            $user->update($attributes);
        } else {
            try {
                app(PlanGate::class)->ensureWithinLimit(auth()->user()->restaurant, 'staff');
            } catch (PlanLimitException $e) {
                $this->addError('staff', $e->getMessage());

                return;
            }

            // PIN-login staff never use a password, but the column is required —
            // give them an unguessable one they can never sign in with.
            $attributes['password'] ??= Str::random(40);
            $user = User::create($attributes + ['is_active' => true]);
        }

        $user->syncRoles([$this->role]);

        $this->reset('showForm', 'editingId', 'name', 'email', 'password', 'pin', 'zone', 'outletId');
        unset($this->staff);
    }

    public function toggle(int $userId): void
    {
        if ($userId === auth()->id()) {
            $this->addError('staff', __('You cannot deactivate your own account.'));

            return;
        }

        $user = User::findOrFail($userId);
        $user->update(['is_active' => ! $user->is_active]);
        unset($this->staff);
    }
}; ?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-xl">Staff</h2>
        <button wire:click="create" class="btn btn-primary btn-sm">Add staff</button>
    </div>

    @error('staff')<div class="alert alert-error py-2 text-sm">{{ $message }}</div>@enderror

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr><th>Name</th><th>Email</th><th>Role</th><th>Zone</th><th>Outlet</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($this->staff as $member)
                    <tr wire:key="user-{{ $member->id }}">
                        <td class="font-medium">{{ $member->name }}</td>
                        <td class="text-sm opacity-70">{{ $member->email }}</td>
                        <td><span class="badge badge-ghost badge-sm capitalize">{{ $member->getRoleNames()->first() }}</span></td>
                        <td>{{ $member->zone ?: '—' }}</td>
                        <td class="text-sm opacity-70">{{ $member->outlet?->name ?: '—' }}</td>
                        <td>
                            <span @class(['badge badge-sm', 'badge-success' => $member->is_active, 'badge-error' => ! $member->is_active])>
                                {{ $member->is_active ? 'Active' : 'Off' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <button wire:click="edit({{ $member->id }})" class="btn btn-ghost btn-xs">Edit</button>
                            @unless ($member->id === auth()->id())
                                <button wire:click="toggle({{ $member->id }})" class="btn btn-ghost btn-xs">
                                    {{ $member->is_active ? 'Disable' : 'Enable' }}
                                </button>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center opacity-60">No staff yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-display text-lg">{{ $editingId ? 'Edit staff' : 'Add staff' }}</h3>

                @if ($errors->any())
                    <div class="alert alert-error mt-3 py-2 text-sm">
                        <ul class="list-disc pl-4">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Name</span>
                        <input type="text" wire:model="name" class="input input-bordered w-full">
                        @error('name')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Email</span>
                        <input type="email" wire:model="email" class="input input-bordered w-full">
                        @error('email')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Role</span>
                        <select wire:model.live="role" class="select select-bordered w-full">
                            @foreach ($this->roleOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('role')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>

                    <label class="block">
                        <span class="mb-1 block text-sm opacity-70">Zone</span>
                        <input type="text" wire:model="zone" class="input input-bordered w-full" placeholder="e.g. A">
                    </label>

                    @if (in_array($role, ['owner', 'receptionist']))
                        <label class="col-span-2 block">
                            <span class="mb-1 block text-sm opacity-70">Password {{ $editingId ? '(leave blank to keep)' : '(min 8 characters)' }}</span>
                            <input type="password" wire:model="password" class="input input-bordered w-full">
                            @error('password')<span class="text-xs text-error">{{ $message }}</span>@enderror
                        </label>
                    @else
                        <label class="col-span-2 block">
                            <span class="mb-1 block text-sm opacity-70">4-digit PIN {{ $editingId ? '(leave blank to keep)' : '' }}</span>
                            <input type="text" inputmode="numeric" wire:model="pin" maxlength="4" class="input input-bordered w-full">
                            @error('pin')<span class="text-xs text-error">{{ $message }}</span>@enderror
                        </label>
                    @endif

                    <label class="col-span-2 block">
                        <span class="mb-1 block text-sm opacity-70">Outlet</span>
                        <select wire:model="outletId" class="select select-bordered w-full">
                            <option value="">— None —</option>
                            @foreach ($this->outlets as $outlet)
                                <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                            @endforeach
                        </select>
                        @error('outletId')<span class="text-xs text-error">{{ $message }}</span>@enderror
                    </label>
                </div>

                <div class="modal-action">
                    <button wire:click="save" class="btn btn-primary btn-sm">{{ $editingId ? 'Save' : 'Add' }}</button>
                    <button wire:click="$set('showForm', false)" class="btn btn-ghost btn-sm">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>
