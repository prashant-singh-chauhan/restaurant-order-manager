<?php

use App\Actions\AcknowledgeServiceRequest;
use App\Actions\OpenTableSessionAction;
use App\Actions\PlaceOrderRoundAction;
use App\Actions\UpdateOrderItemStatus;
use App\Enums\OrderItemStatus;
use App\Enums\PlacedByType;
use App\Enums\ServiceRequestStatus;
use App\Enums\SessionStatus;
use App\Models\ServiceRequest;
use App\Models\Table;
use App\Models\TableSession;
use App\Services\MenuService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public ?int $tableId = null;

    /** @var array<string, int> item_uuid => qty */
    public array $draft = [];

    public string $roundNotes = '';

    public string $menuSearch = '';

    /**
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $restaurant = auth()->user()->restaurant_id;

        return [
            "echo-private:restaurant.{$restaurant}.reception,.App\\Events\\ServiceRequested" => '$refresh',
            "echo-private:restaurant.{$restaurant}.reception,.App\\Events\\OrderRoundPlaced" => '$refresh',
        ];
    }

    /** The waiter's assigned zone, if any — an empty zone sees every table. */
    #[Computed]
    public function zone(): ?string
    {
        return auth()->user()->zone;
    }

    /**
     * The waiter's tables, scoped to their zone when one is assigned.
     */
    #[Computed]
    public function tables()
    {
        return Table::query()
            ->when($this->zone, fn ($q) => $q->where('zone', $this->zone))
            ->with(['sessions' => fn ($q) => $q->whereIn('status', [
                SessionStatus::Open->value,
                SessionStatus::BillRequested->value,
            ])->with('orders.items')])
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function selectedTable(): ?Table
    {
        return $this->tableId ? $this->tables->firstWhere('id', $this->tableId) : null;
    }

    #[Computed]
    public function activeSession(): ?TableSession
    {
        return $this->selectedTable?->sessions->first();
    }

    /**
     * The restaurant menu read model, filtered by the quick-search box.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function menu(): array
    {
        $categories = app(MenuService::class)->forRestaurant(auth()->user()->restaurant)['categories'] ?? [];
        $query = trim(mb_strtolower($this->menuSearch));

        if ($query === '') {
            return $categories;
        }

        return collect($categories)->map(function (array $category) use ($query): array {
            $category['items'] = array_values(array_filter(
                $category['items'],
                fn (array $item) => str_contains(mb_strtolower($item['name']), $query),
            ));

            return $category;
        })->filter(fn (array $category) => $category['items'] !== [])->values()->all();
    }

    #[Computed]
    public function pendingServiceRequests()
    {
        return ServiceRequest::where('status', ServiceRequestStatus::Pending->value)
            ->when($this->tableId, fn ($q) => $q->where('table_id', $this->tableId))
            ->with('table')
            ->latest()
            ->get();
    }

    /**
     * A zone-assigned waiter may only touch tables in their own zone. This is the
     * server-side boundary — hiding the tile is not enough.
     */
    private function assertInZone(Table $table): void
    {
        abort_if($this->zone !== null && $table->zone !== $this->zone, 403, 'That table is outside your zone.');
    }

    public function selectTable(int $tableId): void
    {
        $table = Table::findOrFail($tableId); // scoped find → own tenant
        $this->assertInZone($table);

        $this->tableId = $tableId;
        $this->draft = [];
        $this->roundNotes = '';
    }

    /**
     * Seat a table the waiter is starting — reuses the guest session opener, so
     * guest scans and waiter-opened tabs are the very same session (one bill).
     */
    public function open(int $tableId, OpenTableSessionAction $opener): void
    {
        $table = Table::findOrFail($tableId);
        $this->assertInZone($table);

        if ($table->sessions()->whereIn('status', [SessionStatus::Open->value, SessionStatus::BillRequested->value])->doesntExist()) {
            $opener->handle($table, auth()->id());
        }

        $this->selectTable($tableId);
        unset($this->tables);
    }

    public function addToDraft(string $uuid): void
    {
        $this->draft[$uuid] = ($this->draft[$uuid] ?? 0) + 1;
    }

    public function removeFromDraft(string $uuid): void
    {
        if (($this->draft[$uuid] ?? 0) > 1) {
            $this->draft[$uuid]--;
        } else {
            unset($this->draft[$uuid]);
        }
    }

    /**
     * Place the drafted round into the active session as a waiter — the same
     * PlaceOrderRoundAction the guest API uses, tagged to this channel/staffer.
     */
    public function placeRound(PlaceOrderRoundAction $action): void
    {
        $session = $this->activeSession;

        if ($session === null || $this->draft === []) {
            return;
        }

        $items = collect($this->draft)
            ->map(fn (int $qty, string $uuid) => ['item_uuid' => $uuid, 'qty' => $qty])
            ->values()
            ->all();

        $action->handle(
            $session,
            $items,
            (string) Str::uuid(),
            PlacedByType::Waiter,
            auth()->id(),
            $this->roundNotes ?: null,
        );

        $this->draft = [];
        $this->roundNotes = '';
        unset($this->tables);
    }

    public function markServed(int $itemId, UpdateOrderItemStatus $action): void
    {
        $item = \App\Models\OrderItem::findOrFail($itemId); // scoped find → own tenant

        if ($item->status !== OrderItemStatus::Voided && $item->status !== OrderItemStatus::Served) {
            $action->handle($item, OrderItemStatus::Served, auth()->user());
        }

        unset($this->tables);
    }

    public function acknowledge(int $requestId, AcknowledgeServiceRequest $action): void
    {
        $action->handle(ServiceRequest::findOrFail($requestId), auth()->user());
        unset($this->pendingServiceRequests);
    }

    public function draftCount(): int
    {
        return array_sum($this->draft);
    }
}; ?>

<div wire:poll.15s class="flex flex-col gap-4 pb-24">
    <div class="flex items-center justify-between">
        <h2 class="font-display text-xl">Floor</h2>
        @if ($this->zone)
            <span class="badge badge-primary">Zone {{ $this->zone }}</span>
        @endif
    </div>

    {{-- Pending service requests --}}
    @if ($this->pendingServiceRequests->isNotEmpty())
        <div class="flex flex-col gap-2">
            @foreach ($this->pendingServiceRequests as $request)
                <div class="alert alert-warning py-2" wire:key="svc-{{ $request->id }}">
                    <span class="text-sm"><strong>{{ $request->table->name }}</strong> — {{ str_replace('_', ' ', $request->type->value) }}</span>
                    <button wire:click="acknowledge({{ $request->id }})" class="btn btn-xs">Got it</button>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Table grid --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        @forelse ($this->tables as $table)
            @php($session = $table->sessions->first())
            <button
                type="button"
                wire:click="selectTable({{ $table->id }})"
                wire:key="tbl-{{ $table->id }}"
                @class([
                    'card p-4 text-left ring-2 transition active:scale-95',
                    'bg-base-200 ring-transparent' => ! $session,
                    'bg-base-200 ring-primary' => $session && $session->status === SessionStatus::BillRequested,
                    'bg-base-200 ring-success/60' => $session && $session->status === SessionStatus::Open,
                ])
            >
                <div class="flex items-center justify-between">
                    <span class="font-display text-lg">{{ $table->name }}</span>
                    <span class="text-[10px] uppercase tracking-wider opacity-50">{{ $table->status->value }}</span>
                </div>
                @if ($session)
                    <div class="mt-1 text-sm text-primary">₹{{ $session->computeTotals()['total'] }}</div>
                    <div class="text-xs opacity-50">{{ $session->orders->count() }} rounds</div>
                @else
                    <div class="mt-1 text-xs opacity-50">Free · tap to seat</div>
                @endif
            </button>
        @empty
            <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">
                No tables{{ $this->zone ? ' in your zone' : '' }} yet.
            </div>
        @endforelse
    </div>

    {{-- Table sheet --}}
    @if ($this->selectedTable)
        <div class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm" wire:click="$set('tableId', null)"></div>
        <div class="fixed inset-x-0 bottom-0 z-50 mx-auto max-h-[88vh] max-w-2xl overflow-y-auto rounded-t-3xl border-t border-white/10 bg-base-200 p-5 pb-8">
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15"></div>

            <div class="flex items-center justify-between">
                <h3 class="font-display text-xl">{{ $this->selectedTable->name }}</h3>
                <button wire:click="$set('tableId', null)" class="btn btn-ghost btn-sm">Close</button>
            </div>

            @if (! $this->activeSession)
                <div class="mt-6 text-center">
                    <p class="text-sm opacity-60">This table is free.</p>
                    <button wire:click="open({{ $this->selectedTable->id }})" class="btn btn-primary mt-3">Seat &amp; start a tab</button>
                </div>
            @else
                {{-- Current tab --}}
                <div class="mt-4 space-y-2">
                    @foreach ($this->activeSession->orders as $order)
                        <div class="rounded-box bg-base-300/40 p-3" wire:key="word-{{ $order->id }}">
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="opacity-60">Round {{ $order->round_no }} · {{ $order->placed_by_type->value }}</span>
                                <span class="badge badge-xs capitalize">{{ $order->status->value }}</span>
                            </div>
                            @foreach ($order->items as $item)
                                <div class="flex items-center justify-between py-1" wire:key="witem-{{ $item->id }}">
                                    <span class="text-sm">{{ $item->qty }}× {{ $item->item_name_snapshot }}
                                        <span class="badge badge-ghost badge-xs capitalize">{{ $item->status->value }}</span>
                                    </span>
                                    @if ($item->status === OrderItemStatus::Ready)
                                        <button wire:click="markServed({{ $item->id }})" class="btn btn-success btn-xs">Serve</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                {{-- Quick add --}}
                <div class="mt-5">
                    <input type="search" wire:model.live.debounce.300ms="menuSearch" placeholder="Add items…" class="input input-bordered w-full">

                    <div class="mt-3 max-h-64 space-y-4 overflow-y-auto">
                        @foreach ($this->menu as $category)
                            <div wire:key="cat-{{ $category['uuid'] }}">
                                <div class="mb-1 text-xs uppercase tracking-wider opacity-50">{{ $category['name'] }}</div>
                                @foreach ($category['items'] as $item)
                                    <div class="flex items-center justify-between py-1.5" wire:key="mi-{{ $item['uuid'] }}">
                                        <div class="min-w-0">
                                            <span class="text-sm {{ $item['is_available'] ? '' : 'opacity-40 line-through' }}">{{ $item['name'] }}</span>
                                            <span class="text-xs opacity-50">₹{{ $item['price'] }}</span>
                                        </div>
                                        @if ($item['is_available'])
                                            <div class="flex items-center gap-2">
                                                @if (! empty($draft[$item['uuid']]))
                                                    <button wire:click="removeFromDraft('{{ $item['uuid'] }}')" class="btn btn-circle btn-ghost btn-xs">−</button>
                                                    <span class="w-4 text-center text-sm">{{ $draft[$item['uuid']] }}</span>
                                                @endif
                                                <button wire:click="addToDraft('{{ $item['uuid'] }}')" class="btn btn-circle btn-primary btn-xs">+</button>
                                            </div>
                                        @else
                                            <span class="badge badge-error badge-xs">86</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>

                    @if ($this->draftCount() > 0)
                        <textarea wire:model="roundNotes" rows="2" placeholder="Kitchen notes (optional)" class="textarea textarea-bordered mt-3 w-full"></textarea>
                        <button wire:click="placeRound" class="btn btn-primary btn-block mt-3">
                            Send {{ $this->draftCount() }} {{ Str::plural('item', $this->draftCount()) }} to kitchen
                        </button>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
