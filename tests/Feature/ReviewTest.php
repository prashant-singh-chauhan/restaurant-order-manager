<?php

use App\Actions\SubmitReviewAction;
use App\Enums\SessionStatus;
use App\Events\LowRatingFlagged;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/**
 * @return array{0: TableSession, 1: MenuItem}
 */
function reviewableSession(): array
{
    $restaurant = Restaurant::factory()->create();
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $item = MenuItem::factory()->forCategory($category)->create(['name' => ['en' => 'Biryani']]);
    $table = Table::factory()->create(['restaurant_id' => $restaurant->id]);
    $session = TableSession::factory()->forTable($table)->withToken('tok')->create();

    return [$session, $item];
}

function postReview(array $payload)
{
    return test()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->postJson(route('guest.api.reviews'), $payload);
}

it('rejects a review with no session token — no fake reviews', function () {
    $this->withCredentials()->postJson(route('guest.api.reviews'), ['rating' => 5])->assertForbidden();
});

it('accepts a review at 47h after close but rejects one at 49h', function () {
    [$session] = reviewableSession();

    $session->update(['status' => SessionStatus::Closed, 'closed_at' => now()->subHours(47)]);
    postReview(['rating' => 5])->assertCreated();

    $session->update(['closed_at' => now()->subHours(49)]);
    postReview(['rating' => 5])->assertStatus(422);
});

it('recalculates a dish rating_avg across N reviews', function () {
    [$session, $item] = reviewableSession();
    $action = app(SubmitReviewAction::class);

    foreach ([5, 4, 3] as $rating) {
        $action->handle($session, $rating, itemId: $item->id);
    }

    $item->refresh();

    expect((float) $item->rating_avg)->toBe(4.0)
        ->and($item->rating_count)->toBe(3);
});

it('keeps a 3-star review private and pings reception', function () {
    Event::fake([LowRatingFlagged::class]);
    [$session] = reviewableSession();

    postReview(['rating' => 3, 'comment' => 'Slow service'])
        ->assertCreated()
        ->assertJson(['is_public' => false, 'google_review_url' => null]);

    Event::assertDispatched(LowRatingFlagged::class);
});

it('shows the Google review link on a happy rating', function () {
    Event::fake([LowRatingFlagged::class]);
    [$session] = reviewableSession();
    $session->restaurant->update(['settings' => ['google_review_url' => 'https://g.page/r/dinesync']]);

    postReview(['rating' => 5])
        ->assertCreated()
        ->assertJson(['is_public' => true, 'google_review_url' => 'https://g.page/r/dinesync']);

    Event::assertNotDispatched(LowRatingFlagged::class);
});
