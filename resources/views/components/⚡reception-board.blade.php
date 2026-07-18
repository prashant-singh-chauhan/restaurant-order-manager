<?php

use App\Actions\AcceptOrderRound;
use App\Actions\AcknowledgeServiceRequest;
use App\Actions\RejectOrderRound;
use App\Enums\OrderStatus;
use App\Enums\ServiceRequestStatus;
use App\Enums\SessionStatus;
use App\Models\Order;
use App\Models\ServiceRequest;
use App\Models\TableSession;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /**
     * Refresh instantly on any reception broadcast (latency); wire:poll is the
     * truth source that keeps the board correct if the socket drops.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $restaurant = auth()->user()->restaurant_id;

        return [
            "echo-private:restaurant.{$restaurant}.reception,.App\\Events\\OrderRoundPlaced" => '$refresh',
            "echo-private:restaurant.{$restaurant}.reception,.App\\Events\\ServiceRequested" => '$refresh',
            "echo-private:restaurant.{$restaurant}.reception,.App\\Events\\BillRequested" => '$refresh',
        ];
    }

    /**
     * Open tabs, newest round first.
     */
    #[Computed]
    public function sessions()
    {
        return TableSession::query()
            ->whereIn('status', [SessionStatus::Open->value, SessionStatus::BillRequested->value])
            ->with(['table', 'orders' => fn ($q) => $q->orderByDesc('round_no'), 'orders.items'])
            ->get();
    }

    #[Computed]
    public function serviceRequests()
    {
        return ServiceRequest::where('status', ServiceRequestStatus::Pending->value)
            ->with('table')
            ->latest()
            ->get();
    }

    public function accept(int $orderId, AcceptOrderRound $action): void
    {
        $action->handle(Order::findOrFail($orderId)); // scoped find → own tenant only
        unset($this->sessions);
    }

    public function reject(int $orderId, RejectOrderRound $action): void
    {
        $action->handle(Order::findOrFail($orderId), auth()->user(), 'Rejected at reception');
        unset($this->sessions);
    }

    public function acknowledge(int $requestId, AcknowledgeServiceRequest $action): void
    {
        $action->handle(ServiceRequest::findOrFail($requestId), auth()->user());
        unset($this->serviceRequests);
    }

    public function statusRing(TableSession $session): string
    {
        return match ($session->status) {
            SessionStatus::BillRequested => 'ring-primary',
            default => $session->orders->contains(fn ($o) => $o->status === OrderStatus::Placed)
                ? 'ring-warning'
                : 'ring-success',
        };
    }
}; ?>

<div wire:poll.10s class="flex flex-col gap-4">
    {{-- Pending service requests --}}
    @if ($this->serviceRequests->isNotEmpty())
        <div class="flex flex-col gap-2">
            @foreach ($this->serviceRequests as $request)
                <div class="alert alert-warning" wire:key="svc-{{ $request->id }}">
                    <span><strong>{{ $request->table->name }}</strong> — {{ str_replace('_', ' ', $request->type->value) }}</span>
                    <button wire:click="acknowledge({{ $request->id }})" class="btn btn-sm">Acknowledge</button>
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @forelse ($this->sessions as $session)
            <div class="card bg-base-200 ring-2 {{ $this->statusRing($session) }}" wire:key="sess-{{ $session->id }}">
                <div class="card-body gap-3 p-4">
                    <div class="flex items-center justify-between">
                        <span class="font-display text-lg">{{ $session->table->name }}</span>
                        <span class="badge badge-sm badge-ghost">{{ $session->orders->count() }} rounds</span>
                    </div>

                    <div class="flex flex-col gap-2">
                        @foreach ($session->orders as $order)
                            <div class="rounded-box bg-base-300/40 p-2" wire:key="ord-{{ $order->id }}">
                                <div class="flex items-center justify-between text-sm">
                                    <span>Round {{ $order->round_no }}</span>
                                    <span class="badge badge-xs capitalize">{{ $order->status->value }}</span>
                                </div>
                                @foreach ($order->items as $item)
                                    <div class="text-xs opacity-70">{{ $item->qty }}× {{ $item->item_name_snapshot }}</div>
                                @endforeach
                                @if ($order->status === \App\Enums\OrderStatus::Placed)
                                    <div class="mt-2 flex gap-2">
                                        <button wire:click="accept({{ $order->id }})" class="btn btn-success btn-xs flex-1">Accept</button>
                                        <button wire:click="reject({{ $order->id }})" class="btn btn-error btn-xs flex-1">Reject</button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div class="flex items-center justify-between border-t border-white/5 pt-2">
                        <span class="text-sm opacity-60">Total</span>
                        <span class="font-medium text-primary">₹{{ $session->computeTotals()['total'] }}</span>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">No open tables.</div>
        @endforelse
    </div>
</div>
