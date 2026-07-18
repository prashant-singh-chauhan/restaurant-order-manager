<?php

use App\Actions\GenerateInvoiceAction;
use App\Actions\ReopenBillAction;
use App\Actions\SettleInvoiceAction;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Models\Invoice;
use App\Models\InvoiceCounter;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function billedSession(Restaurant $restaurant, string $orderId = 'order_X'): TableSession
{
    $table = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())
        ->create(['status' => TableStatus::BillRequested]);
    $session = TableSession::factory()->forTable($table)->create(['status' => SessionStatus::BillRequested]);
    $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create([
        'unit_price' => 200,
        'qty' => 1,
        'status' => OrderItemStatus::Accepted,
    ]);

    $invoice = (new GenerateInvoiceAction)->handle($session);
    $invoice->update(['gateway_order_id' => $orderId]);

    return $session->fresh();
}

it('reopens an unpaid tab, releases the invoice number, and frees ordering again', function () {
    $restaurant = Restaurant::factory()->create();
    $session = billedSession($restaurant);
    $invoice = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->firstOrFail();

    expect($invoice->invoice_no)->toEndWith('/0001');

    (new ReopenBillAction)->handle($session);

    expect(Invoice::withoutGlobalScopes()->where('session_id', $session->id)->exists())->toBeFalse()
        ->and($session->fresh()->status)->toBe(SessionStatus::Open)
        ->and($session->table->fresh()->status)->toBe(TableStatus::Occupied)
        ->and(InvoiceCounter::where('restaurant_id', $restaurant->id)->value('next_no'))->toBe(1);

    // The released number is reused — the sequence stays gapless.
    $again = (new GenerateInvoiceAction)->handle($session->fresh());
    expect($again->invoice_no)->toEndWith('/0001');
});

it('refuses to reopen a paid bill', function () {
    $restaurant = Restaurant::factory()->create();
    $session = billedSession($restaurant);
    $invoice = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->firstOrFail();
    (new SettleInvoiceAction)->handle($invoice, PaymentMode::Cash);

    expect(fn () => (new ReopenBillAction)->handle($session->fresh()))
        ->toThrow(ValidationException::class);
});

it('refuses to reopen when money has already been collected', function () {
    $restaurant = Restaurant::factory()->create();
    $session = billedSession($restaurant);
    $invoice = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->firstOrFail();
    Payment::factory()->forInvoice($invoice)->create(['status' => PaymentStatus::Captured]);

    expect(fn () => (new ReopenBillAction)->handle($session->fresh()))
        ->toThrow(ValidationException::class);
});

it('refuses to reopen once a later bill has taken the next number', function () {
    $restaurant = Restaurant::factory()->create();
    $sessionA = billedSession($restaurant, 'order_A'); // 0001
    billedSession($restaurant, 'order_B');             // 0002 — now the latest

    expect(fn () => (new ReopenBillAction)->handle($sessionA->fresh()))
        ->toThrow(ValidationException::class);

    // Nothing was mutated — the invoice and session survive intact.
    expect(Invoice::withoutGlobalScopes()->where('session_id', $sessionA->id)->exists())->toBeTrue()
        ->and($sessionA->fresh()->status)->toBe(SessionStatus::BillRequested);
});
