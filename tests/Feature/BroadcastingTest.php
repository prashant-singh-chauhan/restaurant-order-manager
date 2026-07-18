<?php

use App\Broadcasting\KdsChannel;
use App\Broadcasting\ReceptionChannel;
use App\Broadcasting\SessionChannel;
use App\Events\OrderRoundPlaced;
use App\Events\TableOccupied;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('broadcasts TableOccupied when a free table is scanned', function () {
    Event::fake([TableOccupied::class]);
    $table = Table::factory()->create();

    $this->get($table->qrUrl());

    Event::assertDispatched(TableOccupied::class);
});

it('broadcasts OrderRoundPlaced when a round is placed', function () {
    Event::fake([OrderRoundPlaced::class]);

    $restaurant = Restaurant::factory()->create();
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())
        ->create(['is_available' => true]);
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    TableSession::factory()->forTable($table)->withToken('tok')->create();

    $this->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->withHeader('Idempotency-Key', 'k1')
        ->postJson(route('guest.api.rounds.store'), ['items' => [['item_uuid' => $item->uuid, 'qty' => 1]]])
        ->assertSuccessful();

    Event::assertDispatched(OrderRoundPlaced::class);
});

it('authorizes the reception channel only for front-of-house staff of that restaurant', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $ownerA = User::factory()->forRestaurant($restaurantA)->role('owner')->create();
    $kitchenA = User::factory()->forRestaurant($restaurantA)->role('kitchen')->create();
    $ownerB = User::factory()->forRestaurant($restaurantB)->role('owner')->create();

    $channel = new ReceptionChannel;

    expect($channel->join($ownerA, $restaurantA->id))->toBeTrue()
        ->and($channel->join($ownerB, $restaurantA->id))->toBeFalse()
        ->and($channel->join($kitchenA, $restaurantA->id))->toBeFalse();
});

it('authorizes a KDS station for kitchen staff but not reception staff, and rejects unknown stations', function () {
    $restaurant = Restaurant::factory()->create();
    $kitchen = User::factory()->forRestaurant($restaurant)->role('kitchen')->create();
    $receptionist = User::factory()->forRestaurant($restaurant)->role('receptionist')->create();

    $channel = new KdsChannel;

    expect($channel->join($kitchen, $restaurant->id, 'kitchen'))->toBeTrue()
        ->and($channel->join($receptionist, $restaurant->id, 'kitchen'))->toBeFalse()
        ->and($channel->join($kitchen, $restaurant->id, 'not-a-station'))->toBeFalse();
});

it('authorizes a guest session channel only for the matching device cookie', function () {
    $sessionA = TableSession::factory()->withToken('token-a')->create();
    TableSession::factory()->withToken('token-b')->create();

    expect(SessionChannel::deviceMatchesSession('token-a', $sessionA->uuid))->toBeTrue()
        ->and(SessionChannel::deviceMatchesSession('token-b', $sessionA->uuid))->toBeFalse()
        ->and(SessionChannel::deviceMatchesSession(null, $sessionA->uuid))->toBeFalse();
});
