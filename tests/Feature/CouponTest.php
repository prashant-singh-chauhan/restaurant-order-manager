<?php

use App\Actions\ApplyCouponAction;
use App\Enums\InvoiceStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function couponInvoice(Restaurant $restaurant, string $subtotal = '1000.00'): Invoice
{
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();

    return Invoice::factory()->forSession($session)->create([
        'subtotal' => $subtotal,
        'service_charge' => '0.00',
        'discount' => '0.00',
        'tax' => '0.00',
        'total' => $subtotal,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

it('rejects a coupon below its minimum order', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none']);
    $coupon = Coupon::factory()->forRestaurant($restaurant)->create(['code' => 'BIG', 'value' => 10, 'min_order' => 2000]);
    $invoice = couponInvoice($restaurant, '1000.00');

    expect(fn () => app(ApplyCouponAction::class)->handle($invoice, 'BIG'))
        ->toThrow(ValidationException::class);

    expect($invoice->fresh()->coupon_id)->toBeNull()
        ->and($coupon->fresh()->used_count)->toBe(0);
});

it('caps a percent coupon at its max_discount', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none']);
    Coupon::factory()->forRestaurant($restaurant)->create([
        'code' => 'HALF', 'value' => 50, 'max_discount' => 100, // 50% of 1000 = 500, capped to 100
    ]);
    $invoice = couponInvoice($restaurant, '1000.00');

    app(ApplyCouponAction::class)->handle($invoice, 'HALF');

    $invoice->refresh();

    expect($invoice->discount)->toBe('100.00')
        ->and($invoice->total)->toBe('900.00'); // 1000 - 100, no tax/service
});

it('rejects a coupon whose usage limit is exhausted', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none']);
    Coupon::factory()->forRestaurant($restaurant)->create([
        'code' => 'ONCE', 'value' => 10, 'usage_limit' => 1, 'used_count' => 1,
    ]);
    $invoice = couponInvoice($restaurant, '1000.00');

    expect(fn () => app(ApplyCouponAction::class)->handle($invoice, 'ONCE'))
        ->toThrow(ValidationException::class);
});

it('rejects a happy-hour coupon outside its window', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none', 'timezone' => 'Asia/Kolkata']);
    Coupon::factory()->forRestaurant($restaurant)->create([
        'code' => 'HAPPY', 'value' => 20,
        // A window that never contains "now": one minute wide, an hour ago.
        'happy_hours' => [[
            'start' => now(config('app.timezone'))->subHours(2)->format('H:i'),
            'end' => now(config('app.timezone'))->subHours(2)->addMinute()->format('H:i'),
        ]],
    ]);
    $invoice = couponInvoice($restaurant, '1000.00');

    expect(fn () => app(ApplyCouponAction::class)->handle($invoice, 'HAPPY'))
        ->toThrow(ValidationException::class);
});

it('applies a flat coupon and re-runs the totals engine (tax after discount)', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'gst']); // 5% GST default
    Coupon::factory()->forRestaurant($restaurant)->flat('200')->create(['code' => 'FLAT200']);
    $invoice = couponInvoice($restaurant, '1000.00');

    app(ApplyCouponAction::class)->handle($invoice, 'FLAT200');

    $invoice->refresh();

    // taxable = 1000 - 200 = 800; GST 5% = 40; total = 840
    expect($invoice->discount)->toBe('200.00')
        ->and($invoice->tax)->toBe('40.00')
        ->and($invoice->total)->toBe('840.00')
        ->and(Coupon::where('code', 'FLAT200')->value('used_count'))->toBe(1);
});

it('refuses a second coupon on the same bill', function () {
    $restaurant = Restaurant::factory()->create(['tax_mode' => 'none']);
    Coupon::factory()->forRestaurant($restaurant)->create(['code' => 'ONE', 'value' => 10]);
    Coupon::factory()->forRestaurant($restaurant)->create(['code' => 'TWO', 'value' => 10]);
    $invoice = couponInvoice($restaurant, '1000.00');

    app(ApplyCouponAction::class)->handle($invoice, 'ONE');

    expect(fn () => app(ApplyCouponAction::class)->handle($invoice->fresh(), 'TWO'))
        ->toThrow(ValidationException::class);
});
