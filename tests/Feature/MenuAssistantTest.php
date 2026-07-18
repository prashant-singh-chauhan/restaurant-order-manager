<?php

use App\Enums\OrderStatus;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => config()->set('services.gemini.key', 'test-key'));

function aiRestaurant(bool $ai = true): Restaurant
{
    return Restaurant::factory()->create([
        'plan_id' => Plan::factory()->create(['features' => ['ai' => $ai], 'limits' => ['ai_credits' => 500]])->id,
    ]);
}

function guestAssistantPost(array $payload)
{
    return test()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->postJson(route('guest.api.assistant'), $payload);
}

function fakeAssistant(array $data): void
{
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]],
            'usageMetadata' => ['promptTokenCount' => 200, 'candidatesTokenCount' => 40],
        ], 200),
    ]);
}

it('answers a menu question grounded in this restaurant only', function () {
    $restaurant = aiRestaurant();
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    MenuItem::factory()->forCategory($category)->create(['name' => ['en' => 'Hyderabadi Biryani']]);

    // Another tenant with a distinctive dish that must NEVER reach the prompt.
    $other = Restaurant::factory()->create();
    $otherCat = MenuCategory::factory()->forRestaurant($other)->create();
    MenuItem::factory()->forCategory($otherCat)->create(['name' => ['en' => 'Secret Lasagne']]);

    TableSession::factory()->forTable(Table::factory()->create(['restaurant_id' => $restaurant->id]))
        ->withToken('tok')->create();

    fakeAssistant(['answer' => 'Our Hyderabadi Biryani is a great choice.', 'on_topic' => true, 'recommendations' => ['Hyderabadi Biryani']]);

    guestAssistantPost(['question' => 'What biryani do you have?'])
        ->assertOk()
        ->assertJson(['on_topic' => true]);

    // Grounding is tenant-scoped: our menu is in the prompt, the other tenant's is not.
    Http::assertSent(function ($request) {
        $body = $request->body();

        return str_contains($body, 'Hyderabadi Biryani') && ! str_contains($body, 'Secret Lasagne');
    });
});

it('surfaces the model refusal for an off-menu question', function () {
    $restaurant = aiRestaurant();
    MenuItem::factory()->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())->create();
    TableSession::factory()->forTable(Table::factory()->create(['restaurant_id' => $restaurant->id]))
        ->withToken('tok')->create();

    fakeAssistant(['answer' => 'I can only help with our menu.', 'on_topic' => false, 'recommendations' => []]);

    guestAssistantPost(['question' => 'What is the capital of France?'])
        ->assertOk()
        ->assertJson(['on_topic' => false]);
});

it('hides the assistant on a plan without AI', function () {
    $restaurant = aiRestaurant(ai: false);
    TableSession::factory()->forTable(Table::factory()->create(['restaurant_id' => $restaurant->id]))
        ->withToken('tok')->create();

    guestAssistantPost(['question' => 'Anything vegan?'])->assertNotFound();
});

it('suggests items ordered together in the past (co-occurrence upsell)', function () {
    $restaurant = aiRestaurant();
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $biryani = MenuItem::factory()->forCategory($category)->create(['name' => ['en' => 'Biryani'], 'is_available' => true]);
    $coke = MenuItem::factory()->forCategory($category)->create(['name' => ['en' => 'Coke'], 'is_available' => true]);

    // A past order where biryani + coke were bought together.
    $pastSession = TableSession::factory()->forTable(Table::factory()->create(['restaurant_id' => $restaurant->id]))->create();
    $order = Order::factory()->forSession($pastSession)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create(['item_id' => $biryani->id]);
    OrderItem::factory()->forOrder($order)->create(['item_id' => $coke->id]);

    // The live guest has biryani in the cart.
    TableSession::factory()->forTable(Table::factory()->create(['restaurant_id' => $restaurant->id]))
        ->withToken('tok')->create();

    test()->withCredentials()->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->postJson(route('guest.api.upsell'), ['item_uuids' => [$biryani->uuid]])
        ->assertOk()
        ->assertJsonFragment(['name' => 'Coke']);
});
