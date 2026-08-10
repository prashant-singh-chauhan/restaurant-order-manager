<?php

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Review;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\GuestPrivacyService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: Restaurant, 1: TableSession, 2: Invoice}
 */
function guestWithData(string $phone = '9800000009'): array
{
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create(['guest_phone' => $phone]);

    $order = Order::factory()->forSession($session)->create();
    OrderItem::factory()->forOrder($order)->create(['item_name_snapshot' => 'Biryani']);
    Review::factory()->forSession($session)->create([
        'rating' => 5,
        'comment' => 'Loved it',
        'photos' => ['a.jpg'],
        'sentiment' => ['label' => 'positive', 'quote' => 'Loved it'],
        'reply' => 'Thanks for saying you loved it!',
        'replied_at' => now(),
    ]);
    $invoice = Invoice::factory()->forSession($session)->create(['status' => InvoiceStatus::Paid, 'total' => '400.00']);
    LoyaltyAccount::factory()->forRestaurant($restaurant)->create(['phone' => $phone, 'points' => 40]);

    return [$restaurant, $session, $invoice];
}

it('exports all data held about a guest', function () {
    [$restaurant] = guestWithData('9800000009');

    $export = app(GuestPrivacyService::class)->export($restaurant, '9800000009');

    expect($export['phone'])->toBe('9800000009')
        ->and($export['loyalty']['points'])->toBe(40)
        ->and($export['visits'])->toHaveCount(1)
        ->and($export['visits'][0]['invoice']['total'])->toBe('400.00')
        ->and($export['visits'][0]['reviews'][0]['comment'])->toBe('Loved it')
        ->and($export['visits'][0]['orders'][0]['items'][0]['name'])->toBe('Biryani');
});

it('forgets a guest — anonymises PII but preserves the invoice', function () {
    [$restaurant, $session, $invoice] = guestWithData('9800000009');

    app(GuestPrivacyService::class)->forget($restaurant, '9800000009');

    // PII scrubbed — including the AI-derived fields that quote the comment…
    $review = Review::withoutGlobalScopes()->where('session_id', $session->id)->sole();
    expect($session->fresh()->guest_phone)->toBeNull()
        ->and($review->comment)->toBeNull()
        ->and($review->photos)->toBeNull()
        ->and($review->sentiment)->toBeNull()
        ->and($review->reply)->toBeNull()
        ->and($review->replied_at)->toBeNull()
        ->and($review->rating)->toBe(5) // anonymous aggregate survives
        ->and(LoyaltyAccount::withoutGlobalScopes()->where('phone', '9800000009')->exists())->toBeFalse();

    // …but the financial record survives, intact.
    $survivor = Invoice::withoutGlobalScopes()->find($invoice->id);
    expect($survivor)->not->toBeNull()
        ->and($survivor->total)->toBe('400.00');
});

it('lets an owner export via the route and blocks a non-owner', function () {
    [$restaurant] = guestWithData('9800000009');
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($owner)->post(route('privacy.export'), ['phone' => '9800000009'])
        ->assertOk()
        ->assertHeader('content-type', 'application/json');

    $this->actingAs($waiter)->get(route('privacy'))->assertForbidden();
});

/**
 * Regression: the phone input used to live outside both forms, joined to the export
 * form via `form=`, and the forget button scraped it with JS that threw. Both buttons
 * must now be plain submits inside the one form that owns the input.
 */
it('renders both actions against a single shared phone input', function () {
    [$restaurant] = guestWithData('9800000009');
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $html = $this->actingAs($owner)->get(route('privacy'))->assertOk()->getContent();

    // The one form that posts to export must own the input and carry the forget button.
    $form = (string) str($html)->after('action="'.route('privacy.export').'"')->before('</form>');

    expect($form)
        ->toContain('formaction="'.route('privacy.forget').'"')
        ->not->toContain('querySelector') // no JS scraping the value across forms
        ->and(substr_count($form, 'name="phone"'))->toBe(1); // no shadow input to fall out of sync
});

it('lets an owner forget via the route and blocks a non-owner', function () {
    [$restaurant, $session] = guestWithData('9800000009');
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($waiter)->post(route('privacy.forget'), ['phone' => '9800000009'])
        ->assertForbidden();
    expect($session->fresh()->guest_phone)->toBe('9800000009');

    $this->actingAs($owner)->post(route('privacy.forget'), ['phone' => '9800000009'])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($session->fresh()->guest_phone)->toBeNull();
});

it('rejects a forget request with no phone', function () {
    [$restaurant, $session] = guestWithData('9800000009');
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->post(route('privacy.forget'), ['phone' => ''])
        ->assertSessionHasErrors('phone');

    expect($session->fresh()->guest_phone)->toBe('9800000009');
});
