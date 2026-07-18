<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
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
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config()->set('services.razorpay.key', 'rzp_test_key');
    config()->set('services.razorpay.secret', 'secret');
});

it('surfaces a bill-requested table on the reception board', function () {
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create(['name' => 'T-07']);
    TableSession::factory()->forTable($table)->create(['status' => SessionStatus::BillRequested]);

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    Livewire::test('reception-board')
        ->assertSee('T-07')
        ->assertSee('Bill requested');
});

it('refunds an online payment from the board only with a valid manager PIN', function () {
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'rfnd_1'], 200)]);

    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();
    $invoice = Invoice::factory()->forSession($session)->create(['status' => InvoiceStatus::PendingPayment, 'total' => '230.00']);
    $payment = Payment::factory()->forInvoice($invoice)->create(['status' => PaymentStatus::Captured, 'amount' => '230.00']);

    User::factory()->forRestaurant($restaurant)->role('owner')->withPin('9999')->create(); // the manager
    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    // Wrong PIN is rejected — nothing refunds.
    Livewire::test('reception-board')
        ->set('billInvoiceId', $invoice->id)
        ->set('managerPin', '0000')
        ->call('refund')
        ->assertHasErrors('managerPin');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Captured);

    // Correct manager PIN refunds and marks the invoice.
    Livewire::test('reception-board')
        ->set('billInvoiceId', $invoice->id)
        ->set('managerPin', '9999')
        ->set('refundReason', 'duplicate charge')
        ->call('refund')
        ->assertHasNoErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Refunded)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Refunded);
});
