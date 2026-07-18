<?php

use App\Actions\CreateTablesInBulk;
use App\Models\ActivityLog;
use App\Models\Outlet;
use App\Models\Table;
use Livewire\Attributes\Computed;
use Livewire\Component;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

new class extends Component
{
    // Bulk create modal
    public bool $showBulkModal = false;

    public ?int $bulkOutletId = null;

    public string $bulkPrefix = 'T-';

    public int $bulkFrom = 1;

    public int $bulkTo = 10;

    public string $bulkZone = '';

    public int $bulkSeats = 4;

    // Preview + regenerate modals
    public ?int $previewTableId = null;

    public ?int $regenTableId = null;

    /**
     * Tables grouped by zone. The tenant scope keeps this to the owner's tables.
     */
    #[Computed]
    public function zones()
    {
        return Table::orderBy('sort_order')->orderBy('name')->get()->groupBy('zone');
    }

    #[Computed]
    public function outlets()
    {
        return Outlet::orderBy('name')->get();
    }

    #[Computed]
    public function previewTable(): ?Table
    {
        return $this->previewTableId ? Table::find($this->previewTableId) : null;
    }

    #[Computed]
    public function previewSvg(): ?string
    {
        return $this->previewTable
            ? QrCode::format('svg')->size(220)->margin(1)->generate($this->previewTable->qrUrl())
            : null;
    }

    public function openBulk(): void
    {
        $this->authorize('create', Table::class);
        $this->bulkOutletId ??= $this->outlets->first()?->id;
        $this->showBulkModal = true;
    }

    public function createBulk(CreateTablesInBulk $action): void
    {
        $this->authorize('create', Table::class);

        $validated = $this->validate([
            'bulkOutletId' => ['required', 'integer'],
            'bulkPrefix' => ['required', 'string', 'max:10'],
            'bulkFrom' => ['required', 'integer', 'min:1'],
            'bulkTo' => ['required', 'integer', 'gte:bulkFrom', 'max:500'],
            'bulkZone' => ['nullable', 'string', 'max:50'],
            'bulkSeats' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        // Scoped find → the outlet must belong to this tenant.
        $outlet = Outlet::findOrFail($validated['bulkOutletId']);

        try {
            $action->handle(
                $outlet,
                $validated['bulkPrefix'],
                $validated['bulkFrom'],
                $validated['bulkTo'],
                $validated['bulkZone'] ?: null,
                $validated['bulkSeats'],
            );
        } catch (\App\Exceptions\PlanLimitException $e) {
            $this->addError('bulkTo', $e->getMessage());

            return;
        }

        $this->showBulkModal = false;
        unset($this->zones);
    }

    public function regenerate(): void
    {
        $table = Table::findOrFail($this->regenTableId);
        $this->authorize('update', $table);

        $from = $table->qr_signature_version;
        $table->regenerateQr();

        ActivityLog::record('table.qr_regenerated', $table, [
            'from' => $from,
            'to' => $table->qr_signature_version,
        ]);

        $this->regenTableId = null;
        unset($this->zones);
    }

    public function deleteTable(int $id): void
    {
        $table = Table::findOrFail($id);
        $this->authorize('delete', $table);
        $table->delete();
        unset($this->zones);
    }
}; ?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-lg">Tables</h2>
        <div class="flex gap-2">
            <a href="{{ route('tables.qr.sheet') }}" class="btn btn-outline btn-sm">Download sheet PDF</a>
            <button wire:click="openBulk" class="btn btn-primary btn-sm">Bulk add</button>
        </div>
    </div>

    @forelse ($this->zones as $zone => $tables)
        <div class="flex flex-col gap-2">
            <div class="divider my-0 justify-start text-sm opacity-70">{{ $zone ?: 'Unzoned' }}</div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($tables as $table)
                    <div class="card bg-base-200" wire:key="table-{{ $table->id }}">
                        <div class="card-body gap-2 p-4">
                            <div class="flex items-center justify-between">
                                <span class="font-medium">{{ $table->name }}</span>
                                @php($status = $table->status->value)
                                <span @class([
                                    'badge badge-sm',
                                    'badge-success' => $status === 'free',
                                    'badge-warning' => $status === 'occupied',
                                    'badge-primary' => $status === 'bill_requested',
                                    'badge-error' => $status === 'needs_cleaning',
                                ])>{{ str_replace('_', ' ', $status) }}</span>
                            </div>

                            <div class="text-xs opacity-60">Seats {{ $table->seats }}</div>

                            <div class="mt-1 flex flex-wrap gap-1">
                                <button wire:click="$set('previewTableId', {{ $table->id }})" class="btn btn-ghost btn-xs">Preview</button>
                                <a href="{{ route('tables.qr.svg', $table) }}" class="btn btn-ghost btn-xs">SVG</a>
                                <a href="{{ route('tables.qr.tent', $table) }}" class="btn btn-ghost btn-xs">PDF</a>
                                <button wire:click="$set('regenTableId', {{ $table->id }})" class="btn btn-ghost btn-xs text-warning">Regen</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="rounded-box bg-base-200 p-8 text-center opacity-70">
            No tables yet. Use <span class="font-medium">Bulk add</span> to create a run.
        </div>
    @endforelse

    {{-- Preview modal --}}
    @if ($this->previewTable)
        <div class="modal modal-open">
            <div class="modal-box text-center">
                <h3 class="mb-3 font-medium">{{ $this->previewTable->name }}</h3>
                <a href="{{ $this->previewTable->qrUrl() }}" target="_blank" rel="noopener"
                    class="mx-auto block w-56 transition hover:opacity-80" title="Open this table's guest page in a new tab">
                    {!! $this->previewSvg !!}
                </a>
                <a href="{{ $this->previewTable->qrUrl() }}" target="_blank" rel="noopener"
                    class="mt-3 block break-all text-xs text-primary underline underline-offset-2">
                    {{ $this->previewTable->qrUrl() }}
                </a>
                <div class="modal-action">
                    <a href="{{ $this->previewTable->qrUrl() }}" target="_blank" rel="noopener" class="btn btn-outline btn-primary btn-sm">Open table ↗</a>
                    <button wire:click="$set('previewTableId', null)" class="btn btn-ghost">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Regenerate confirm modal --}}
    @if ($regenTableId)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-medium">Regenerate this QR?</h3>
                <p class="mt-2 text-sm opacity-80">
                    Every printed copy of this table's QR will stop working immediately. Anyone
                    scanning an old tent card will be turned away. This cannot be undone.
                </p>
                <div class="modal-action">
                    <button wire:click="$set('regenTableId', null)" class="btn btn-ghost">Cancel</button>
                    <button wire:click="regenerate" class="btn btn-warning">Regenerate</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Bulk create modal --}}
    @if ($showBulkModal)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="mb-4 font-medium">Bulk add tables</h3>

                <div class="flex flex-col gap-3">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm">Outlet</span>
                        <select wire:model="bulkOutletId" class="select w-full">
                            @foreach ($this->outlets as $outlet)
                                <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                            @endforeach
                        </select>
                        @error('bulkOutletId') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>

                    <div class="grid grid-cols-3 gap-2">
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Prefix</span>
                            <input type="text" wire:model="bulkPrefix" class="input w-full">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">From</span>
                            <input type="number" min="1" wire:model="bulkFrom" class="input w-full">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">To</span>
                            <input type="number" min="1" wire:model="bulkTo" class="input w-full">
                            @error('bulkTo') <span class="text-sm text-error">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Zone</span>
                            <input type="text" wire:model="bulkZone" class="input w-full">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Seats</span>
                            <input type="number" min="1" wire:model="bulkSeats" class="input w-full">
                        </label>
                    </div>

                    <div class="alert alert-info text-sm">
                        Creates {{ max(0, (int) $bulkTo - (int) $bulkFrom + 1) }} tables:
                        {{ $bulkPrefix }}{{ str_pad((string) $bulkFrom, strlen((string) $bulkTo), '0', STR_PAD_LEFT) }}
                        … {{ $bulkPrefix }}{{ $bulkTo }}
                    </div>
                </div>

                <div class="modal-action">
                    <button wire:click="$set('showBulkModal', false)" class="btn btn-ghost">Cancel</button>
                    <button wire:click="createBulk" class="btn btn-primary">Create</button>
                </div>
            </div>
        </div>
    @endif
</div>
