<?php

use App\Actions\AcceptOrderRound;
use App\Actions\AcknowledgeServiceRequest;
use App\Actions\RejectOrderRound;
use App\Actions\UpdateOrderItemStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceRequestType;
use App\Events\OrderItemStatusUpdated;
use App\Events\OrderRoundAccepted;
use App\Events\OrderRoundRejected;
use App\Events\ServiceRequested;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\ServiceRequest;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('allows legal item status transitions and stamps timestamps', function () {
    Event::fake([OrderItemStatusUpdated::class]);
    $restaurant = Restaurant::factory()->create();
    $staff = User::factory()->forRestaurant($restaurant)->create();
    $order = Order::factory()->create(['restaurant_id' => $restaurant->id]);
    $item = OrderItem::factory()->forOrder($order)->create(['status' => OrderItemStatus::Accepted]);

    $action = new UpdateOrderItemStatus;
    $action->handle($item, OrderItemStatus::Preparing, $staff);
    $action->handle($item->fresh(), OrderItemStatus::Ready, $staff);
    $served = $action->handle($item->fresh(), OrderItemStatus::Served, $staff);

    expect($served->status)->toBe(OrderItemStatus::Served)
        ->and($served->ready_at)->not->toBeNull()
        ->and($served->served_at)->not->toBeNull();

    Event::assertDispatched(OrderItemStatusUpdated::class);
});

it('rejects an illegal item status jump', function () {
    $restaurant = Restaurant::factory()->create();
    $staff = User::factory()->forRestaurant($restaurant)->create();
    $item = OrderItem::factory()
        ->forOrder(Order::factory()->create(['restaurant_id' => $restaurant->id]))
        ->create(['status' => OrderItemStatus::Placed]);

    expect(fn () => (new UpdateOrderItemStatus)->handle($item, OrderItemStatus::Served, $staff))
        ->toThrow(ValidationException::class);

    expect($item->fresh()->status)->toBe(OrderItemStatus::Placed);
});

it('accepts a placed round and its items, and broadcasts', function () {
    Event::fake([OrderRoundAccepted::class]);
    $restaurant = Restaurant::factory()->create();
    $order = Order::factory()->create(['restaurant_id' => $restaurant->id, 'status' => OrderStatus::Placed]);
    OrderItem::factory()->forOrder($order)->create(['status' => OrderItemStatus::Placed]);

    (new AcceptOrderRound)->handle($order);

    expect($order->fresh()->status)->toBe(OrderStatus::Accepted)
        ->and($order->items()->first()->status)->toBe(OrderItemStatus::Accepted);
    Event::assertDispatched(OrderRoundAccepted::class);
});

it('rejects a round with a reason, voiding its items, and broadcasts', function () {
    Event::fake([OrderRoundRejected::class]);
    $restaurant = Restaurant::factory()->create();
    $staff = User::factory()->forRestaurant($restaurant)->create();
    $order = Order::factory()->create(['restaurant_id' => $restaurant->id, 'status' => OrderStatus::Placed]);
    OrderItem::factory()->forOrder($order)->create(['status' => OrderItemStatus::Placed]);

    (new RejectOrderRound)->handle($order, $staff, 'Out of stock');

    expect($order->fresh()->status)->toBe(OrderStatus::Rejected)
        ->and($order->items()->first()->status)->toBe(OrderItemStatus::Voided)
        ->and($order->items()->first()->void_reason)->toBe('Out of stock');
    Event::assertDispatched(OrderRoundRejected::class);
});

it('will not accept a round that was already actioned', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Accepted]);

    expect(fn () => (new AcceptOrderRound)->handle($order))->toThrow(ValidationException::class);
});

it('acknowledges a service request', function () {
    $restaurant = Restaurant::factory()->create();
    $staff = User::factory()->forRestaurant($restaurant)->create();
    $request = ServiceRequest::factory()->create(['restaurant_id' => $restaurant->id]);

    (new AcknowledgeServiceRequest)->handle($request, $staff);

    expect($request->fresh()->status)->toBe(ServiceRequestStatus::Acknowledged)
        ->and($request->fresh()->acknowledged_by)->toBe($staff->id);
});

it('lets a guest call for service, broadcasting to reception', function () {
    Event::fake([ServiceRequested::class]);
    $session = TableSession::factory()->withToken('tok')->create();

    $this->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->postJson(route('guest.api.service'), ['type' => ServiceRequestType::Water->value])
        ->assertCreated();

    expect(ServiceRequest::withoutGlobalScopes()->where('session_id', $session->id)->count())->toBe(1);
    Event::assertDispatched(ServiceRequested::class);
});
