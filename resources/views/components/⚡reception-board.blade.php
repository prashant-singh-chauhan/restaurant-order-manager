<?php

use App\Actions\AcceptOrderRound;
use App\Actions\AcknowledgeServiceRequest;
use App\Actions\ApplyCouponAction;
use App\Actions\GenerateInvoiceAction;
use App\Actions\RefundInvoiceAction;
use App\Actions\RejectOrderRound;
use App\Actions\RequestBillAction;
use App\Actions\SettleInvoiceAction;
use Illuminate\Validation\ValidationException;
use App\Enums\OrderStatus;
use App\Enums\PaymentMode;
use App\Enums\ServiceRequestStatus;
use App\Enums\SessionStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ServiceRequest;
use App\Models\TableSession;
use App\Support\ManagerPin;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public ?int $billInvoiceId = null;

    public bool $showRefund = false;

    public string $refundReason = '';

    public string $managerPin = '';

    public string $couponCode = '';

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

    /**
     * Request the bill (if still open) and generate the invoice, then show it.
     */
    public function openBill(int $sessionId, RequestBillAction $requestBill, GenerateInvoiceAction $generate): void
    {
        $session = TableSession::findOrFail($sessionId);

        if ($session->status === SessionStatus::Open) {
            $requestBill->handle($session);
        }

        $this->billInvoiceId = $generate->handle($session)->id;
        unset($this->sessions);
    }

    #[Computed]
    public function billInvoice(): ?Invoice
    {
        return $this->billInvoiceId
            ? Invoice::with('session.table', 'payments')->find($this->billInvoiceId)
            : null;
    }

    /**
     * Apply a coupon to the open bill. Every rule is enforced in the action; here
     * we only surface the reason it was rejected.
     */
    public function applyCoupon(ApplyCouponAction $action): void
    {
        try {
            $action->handle(Invoice::findOrFail($this->billInvoiceId), mb_strtoupper(trim($this->couponCode)));
            $this->couponCode = '';
            unset($this->billInvoice);
        } catch (ValidationException $e) {
            $this->addError('couponCode', $e->errors()['coupon'][0] ?? __('That code is not valid.'));
        }
    }

    public function settle(string $mode, SettleInvoiceAction $settle): void
    {
        $settle->handle(Invoice::findOrFail($this->billInvoiceId), PaymentMode::from($mode), auth()->user());
        $this->billInvoiceId = null;
        unset($this->sessions);
    }

    /**
     * Reverse an online charge. Money leaving the till needs a manager PIN — any
     * receptionist device can start it, but only a manager's PIN authorises it.
     */
    public function refund(RefundInvoiceAction $action): void
    {
        $manager = ManagerPin::verify(auth()->user()->restaurant, $this->managerPin);

        if ($manager === null) {
            $this->addError('managerPin', __('A manager PIN is required to refund.'));

            return;
        }

        $action->handle(Invoice::findOrFail($this->billInvoiceId), $manager, $this->refundReason ?: null);

        $this->reset('showRefund', 'refundReason', 'managerPin', 'billInvoiceId');
        unset($this->sessions);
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
                        @if ($session->status === SessionStatus::BillRequested)
                            <span class="badge badge-sm badge-primary gap-1">🧾 Bill requested</span>
                        @else
                            <span class="badge badge-sm badge-ghost">{{ $session->orders->count() }} rounds</span>
                        @endif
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

                    <button wire:click="openBill({{ $session->id }})" @class([
                        'btn btn-sm btn-block',
                        'btn-primary animate-pulse' => $session->status === SessionStatus::BillRequested,
                        'btn-outline btn-primary' => $session->status !== SessionStatus::BillRequested,
                    ])>
                        {{ $session->status === SessionStatus::BillRequested ? 'Settle bill' : 'Bill' }}
                    </button>
                </div>
            </div>
        @empty
            <div class="rounded-box col-span-full bg-base-200 p-10 text-center opacity-60">No open tables.</div>
        @endforelse
    </div>

    {{-- Bill / settlement modal --}}
    @if ($this->billInvoice)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-display text-lg">Bill — {{ $this->billInvoice->session->table->name }}</h3>
                <div class="mt-1 text-xs opacity-60">{{ $this->billInvoice->invoice_no }}</div>

                <div class="mt-4 space-y-1 text-sm">
                    <div class="flex justify-between"><span class="opacity-60">Subtotal</span><span>₹{{ $this->billInvoice->subtotal }}</span></div>
                    @if ((float) $this->billInvoice->discount > 0)
                        <div class="flex justify-between text-success"><span class="opacity-80">Discount</span><span>−₹{{ $this->billInvoice->discount }}</span></div>
                    @endif
                    @if ((float) $this->billInvoice->service_charge > 0)
                        <div class="flex justify-between"><span class="opacity-60">Service charge</span><span>₹{{ $this->billInvoice->service_charge }}</span></div>
                    @endif
                    @if (! empty($this->billInvoice->tax_breakup))
                        <div class="flex justify-between"><span class="opacity-60">CGST</span><span>₹{{ $this->billInvoice->tax_breakup['cgst'] }}</span></div>
                        <div class="flex justify-between"><span class="opacity-60">SGST</span><span>₹{{ $this->billInvoice->tax_breakup['sgst'] }}</span></div>
                    @endif
                    @if ((float) $this->billInvoice->rounding != 0)
                        <div class="flex justify-between"><span class="opacity-60">Rounding</span><span>₹{{ $this->billInvoice->rounding }}</span></div>
                    @endif
                    <div class="flex justify-between border-t border-white/5 pt-1 font-semibold text-primary"><span>Total</span><span>₹{{ $this->billInvoice->total }}</span></div>
                </div>

                @php($capturedOnline = $this->billInvoice->payments->where('status', \App\Enums\PaymentStatus::Captured))

                @if ($this->billInvoice->status === \App\Enums\InvoiceStatus::Paid)
                    <div class="alert alert-success mt-4">Paid · {{ $this->billInvoice->payment_mode?->value }}</div>
                @elseif ($this->billInvoice->status === \App\Enums\InvoiceStatus::Refunded)
                    <div class="alert alert-warning mt-4">Refunded</div>
                @else
                    @if ($capturedOnline->isNotEmpty())
                        <div class="alert alert-info mt-4 text-sm">
                            Collected online: ₹{{ $capturedOnline->sum(fn ($p) => (float) $p->amount) }} — the balance settles the rest.
                        </div>
                    @endif

                    {{-- Coupon --}}
                    @unless ($this->billInvoice->coupon_id)
                        <div class="mt-4">
                            <div class="join w-full">
                                <input type="text" wire:model="couponCode" placeholder="Coupon code" class="input input-bordered join-item flex-1 uppercase">
                                <button wire:click="applyCoupon" class="btn btn-outline btn-primary join-item">Apply</button>
                            </div>
                            @error('couponCode')<div class="mt-1 text-xs text-error">{{ $message }}</div>@enderror
                        </div>
                    @endunless

                    <div class="mt-4">
                        <div class="mb-2 text-sm opacity-70">Settle with</div>
                        <div class="join w-full">
                            <button wire:click="settle('cash')" class="btn btn-primary join-item flex-1">Cash</button>
                            <button wire:click="settle('card')" class="btn btn-primary join-item flex-1">Card</button>
                            <button wire:click="settle('upi')" class="btn btn-primary join-item flex-1">UPI</button>
                        </div>
                    </div>
                @endif

                {{-- Refund a collected online charge (manager PIN) --}}
                @if ($capturedOnline->isNotEmpty())
                    @if (! $showRefund)
                        <button wire:click="$set('showRefund', true)" class="btn btn-ghost btn-error btn-sm mt-3">Refund online payment</button>
                    @else
                        <div class="mt-3 rounded-box border border-error/30 bg-error/5 p-3">
                            <div class="text-sm font-medium text-error">Refund ₹{{ $capturedOnline->sum(fn ($p) => (float) $p->amount) }}</div>
                            <input type="text" wire:model="refundReason" placeholder="Reason (optional)" class="input input-sm mt-2 w-full">
                            <input type="password" inputmode="numeric" wire:model="managerPin" placeholder="Manager PIN" class="input input-sm mt-2 w-full">
                            @error('managerPin')<div class="mt-1 text-xs text-error">{{ $message }}</div>@enderror
                            <div class="mt-2 flex gap-2">
                                <button wire:click="refund" class="btn btn-error btn-sm flex-1">Confirm refund</button>
                                <button wire:click="$set('showRefund', false)" class="btn btn-ghost btn-sm">Cancel</button>
                            </div>
                        </div>
                    @endif
                @endif

                <div class="modal-action">
                    <a href="{{ route('billing.thermal', $this->billInvoice) }}" target="_blank" class="btn btn-outline btn-sm">Print</a>
                    <a href="{{ route('billing.pdf', $this->billInvoice) }}" class="btn btn-outline btn-sm">PDF</a>
                    <button wire:click="$set('billInvoiceId', null)" class="btn btn-ghost btn-sm">Close</button>
                </div>
            </div>
        </div>
    @endif
</div>
