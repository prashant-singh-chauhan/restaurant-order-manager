<?php

use App\Actions\SettleInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\LoyaltyTier;
use App\Enums\PaymentMode;
use App\Exceptions\InsufficientPointsException;
use App\Models\Invoice;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Services\LoyaltyService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function loyaltyRestaurant(bool $loyalty = true): Restaurant
{
    return Restaurant::factory()->create([
        'plan_id' => Plan::factory()->create(['features' => ['loyalty' => $loyalty]])->id,
    ]);
}

function billFor(Restaurant $restaurant, string $total, string $phone = '9800000001'): Invoice
{
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create(['guest_phone' => $phone]);

    return Invoice::factory()->forSession($session)->create([
        'total' => $total,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

it('earns points on settlement with a correct balance_after', function () {
    $restaurant = loyaltyRestaurant();
    $invoice = billFor($restaurant, '450.00'); // ₹10/pt → 45 points

    (new SettleInvoiceAction)->handle($invoice, PaymentMode::Cash);

    $account = LoyaltyAccount::withoutGlobalScopes()->where('phone', '9800000001')->first();

    expect($account->points)->toBe(45)
        ->and($account->lifetime_points)->toBe(45)
        ->and(LoyaltyTransaction::withoutGlobalScopes()->where('loyalty_account_id', $account->id)->value('balance_after'))->toBe(45);
});

it('keeps balance_after correct across a chain of transactions', function () {
    $restaurant = loyaltyRestaurant();
    $account = LoyaltyAccount::factory()->forRestaurant($restaurant)->create(['points' => 100, 'lifetime_points' => 100]);
    $service = app(LoyaltyService::class);

    $service->redeem($account, 30);          // 100 → 70
    $service->redeem($account->fresh(), 20); // 70 → 50

    $chain = LoyaltyTransaction::withoutGlobalScopes()
        ->where('loyalty_account_id', $account->id)->orderBy('id')->pluck('balance_after');

    expect($chain->all())->toBe([70, 50])
        ->and($account->fresh()->points)->toBe(50);
});

it('never lets a redemption drive the balance negative', function () {
    $restaurant = loyaltyRestaurant();
    $account = LoyaltyAccount::factory()->forRestaurant($restaurant)->create(['points' => 20]);

    expect(fn () => app(LoyaltyService::class)->redeem($account, 50))
        ->toThrow(InsufficientPointsException::class);

    expect($account->fresh()->points)->toBe(20); // unchanged
});

it('promotes the tier when lifetime points cross the threshold', function () {
    $restaurant = loyaltyRestaurant();
    // ₹10,000 at ₹10/pt = 1000 points → Silver threshold.
    $invoice = billFor($restaurant, '10000.00', '9811111111');

    (new SettleInvoiceAction)->handle($invoice, PaymentMode::Upi);

    $account = LoyaltyAccount::withoutGlobalScopes()->where('phone', '9811111111')->first();

    expect($account->lifetime_points)->toBe(1000)
        ->and($account->tier)->toBe(LoyaltyTier::Silver);
});

it('does not earn on a plan without loyalty', function () {
    $restaurant = loyaltyRestaurant(loyalty: false);
    $invoice = billFor($restaurant, '450.00');

    (new SettleInvoiceAction)->handle($invoice, PaymentMode::Cash);

    expect(LoyaltyAccount::withoutGlobalScopes()->count())->toBe(0);
});

it('does not double-earn if settlement is retried', function () {
    $restaurant = loyaltyRestaurant();
    $invoice = billFor($restaurant, '450.00');

    $settle = new SettleInvoiceAction;
    $settle->handle($invoice, PaymentMode::Cash);
    $settle->handle($invoice->fresh(), PaymentMode::Cash); // idempotent + no second earn

    $account = LoyaltyAccount::withoutGlobalScopes()->where('phone', '9800000001')->first();

    expect($account->points)->toBe(45)
        ->and(LoyaltyTransaction::withoutGlobalScopes()->where('loyalty_account_id', $account->id)->count())->toBe(1);
});
