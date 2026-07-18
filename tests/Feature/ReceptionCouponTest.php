<?php

use App\Enums\InvoiceStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('lets reception apply a coupon to the open bill and rejects a bad code', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none']);
    Coupon::factory()->forRestaurant($restaurant)->flat('150')->create(['code' => 'GET150']);

    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();
    $invoice = Invoice::factory()->forSession($session)->create([
        'subtotal' => '1000.00', 'service_charge' => '0.00', 'discount' => '0.00',
        'total' => '1000.00', 'status' => InvoiceStatus::Unpaid,
    ]);

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    // A bad code surfaces an error and changes nothing.
    Livewire::test('reception-board')
        ->set('billInvoiceId', $invoice->id)
        ->set('couponCode', 'NOPE')
        ->call('applyCoupon')
        ->assertHasErrors('couponCode');

    expect($invoice->fresh()->coupon_id)->toBeNull();

    // A good code applies the discount.
    Livewire::test('reception-board')
        ->set('billInvoiceId', $invoice->id)
        ->set('couponCode', 'get150')
        ->call('applyCoupon')
        ->assertHasNoErrors();

    expect($invoice->fresh()->discount)->toBe('150.00')
        ->and($invoice->fresh()->total)->toBe('850.00');
});
