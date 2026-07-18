<?php

use App\Actions\SubmitReviewAction;
use App\Enums\AiFeature;
use App\Jobs\AnalyzeReviewSentiment;
use App\Jobs\GenerateReplyDraft;
use App\Models\AiUsageLog;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Review;
use App\Models\TableSession;
use App\Models\User;
use App\Services\ChargeAiCredit;
use App\Services\GeminiService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config()->set('services.gemini.key', 'test-key');
});

function aiReview(array $attributes = [], ?bool $ai = true): Review
{
    $restaurant = Restaurant::factory()->create([
        'plan_id' => Plan::factory()->create(['features' => ['ai' => $ai], 'limits' => ['ai_credits' => 500]])->id,
    ]);
    $session = TableSession::factory()->create(['restaurant_id' => $restaurant->id]);

    return Review::factory()->forSession($session)->create($attributes);
}

function fakeGeminiJson(array $data): void
{
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]],
            'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 40],
        ], 200),
    ]);
}

it('parses review sentiment into the review and logs usage', function () {
    $review = aiReview(['rating' => 2, 'comment' => 'Slow service and cold food']);
    fakeGeminiJson(['sentiment' => 'negative', 'topics' => ['service', 'food'], 'summary' => 'Slow, cold']);

    (new AnalyzeReviewSentiment($review))->handle(app(GeminiService::class), app(ChargeAiCredit::class));

    $review->refresh();

    expect($review->sentiment['sentiment'])->toBe('negative')
        ->and($review->sentiment['topics'])->toBe(['service', 'food'])
        ->and(AiUsageLog::withoutGlobalScopes()->where('feature', AiFeature::AnalyzeSentiment->value)->count())->toBe(1);
});

it('skips sentiment analysis for a review with no comment', function () {
    $review = aiReview(['rating' => 5, 'comment' => null]);
    fakeGeminiJson(['sentiment' => 'positive', 'topics' => []]);

    (new AnalyzeReviewSentiment($review))->handle(app(GeminiService::class), app(ChargeAiCredit::class));

    expect($review->fresh()->sentiment)->toBeNull()
        ->and(AiUsageLog::withoutGlobalScopes()->count())->toBe(0);
});

it('drafts a reply without publishing it', function () {
    $review = aiReview(['rating' => 4, 'comment' => 'Lovely biryani']);
    fakeGeminiJson(['reply' => 'Thank you so much — see you again soon!']);

    (new GenerateReplyDraft($review))->handle(app(GeminiService::class), app(ChargeAiCredit::class));

    $review->refresh();

    expect($review->reply)->toBe('Thank you so much — see you again soon!')
        ->and($review->replied_at)->toBeNull(); // draft only
});

it('auto-queues sentiment analysis when a commented review is submitted on an AI plan', function () {
    Bus::fake();
    $review = aiReview(['comment' => 'Great vibe'], ai: true);

    // Re-run the guarded dispatch path via SubmitReviewAction indirectly:
    app(SubmitReviewAction::class)->handle($review->session, 4, 'Great vibe');

    Bus::assertDispatched(AnalyzeReviewSentiment::class);
});

it('does not queue sentiment analysis on a plan without AI', function () {
    Bus::fake();
    $review = aiReview([], ai: false);

    app(SubmitReviewAction::class)->handle($review->session, 4, 'Nice');

    Bus::assertNotDispatched(AnalyzeReviewSentiment::class);
});

it('lets an owner publish a reply from the insights dashboard', function () {
    $review = aiReview(['rating' => 5, 'comment' => 'Perfect', 'reply' => 'Thanks!']);
    $owner = User::factory()->forRestaurant($review->restaurant)->role('owner')->create();

    Livewire::actingAs($owner)->test('review-insights')
        ->call('openReply', $review->id)
        ->set('replyText', 'Thank you, come again!')
        ->call('publishReply');

    $review->refresh();

    expect($review->reply)->toBe('Thank you, come again!')
        ->and($review->replied_at)->not->toBeNull();
});
