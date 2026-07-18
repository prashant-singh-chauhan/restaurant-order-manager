<?php

use App\Actions\RefundInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config()->set('services.razorpay.key', 'rzp_test_key');
    config()->set('services.razorpay.secret', 'secret');
});

it('refunds every captured payment, marks the invoice refunded, and audits it', function () {
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'rfnd_1'], 200)]);

    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();
    $invoice = Invoice::factory()->forSession($session)->create([
        'status' => InvoiceStatus::Paid,
        'payment_mode' => PaymentMode::Upi,
        'total' => '230.00',
    ]);
    $payment = Payment::factory()->forInvoice($invoice)->create([
        'gateway_ref' => 'pay_R',
        'amount' => '230.00',
        'status' => PaymentStatus::Captured,
    ]);

    $manager = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $this->actingAs($manager);

    app(RefundInvoiceAction::class)->handle($invoice, $manager, 'wrong table charged');

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Refunded)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->fresh()->refunded_at)->not->toBeNull()
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'invoice.refunded')->count())->toBe(1);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/pay_R/refund'));
});
