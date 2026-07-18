<?php

use App\Actions\EnrichMenuItem;
use App\Enums\AiFeature;
use App\Enums\ContentSource;
use App\Exceptions\AiCreditsExhaustedException;
use App\Exceptions\GeminiRateLimitException;
use App\Jobs\EstimateNutrition;
use App\Models\AiUsageLog;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\ChargeAiCredit;
use App\Services\GeminiService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => config()->set('services.gemini.key', 'test-key'));

function aiItem(?ContentSource $calorieSource = null, ?int $aiCredits = 500): MenuItem
{
    $restaurant = Restaurant::factory()->create([
        'plan_id' => Plan::factory()->create(['limits' => ['ai_credits' => $aiCredits]])->id,
    ]);
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();

    return MenuItem::factory()->forCategory($category)->create([
        'name' => ['en' => 'Paneer Butter Masala'],
        'calories' => $calorieSource ? 999 : null,
        'calorie_source' => $calorieSource,
    ]);
}

function fakeGemini(array $data, int $tokensIn = 120, int $tokensOut = 30): void
{
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]],
            'usageMetadata' => ['promptTokenCount' => $tokensIn, 'candidatesTokenCount' => $tokensOut],
        ], 200),
    ]);
}

it('parses Gemini nutrition into calories + macros and logs the usage', function () {
    $item = aiItem();
    fakeGemini(['calories' => 450, 'macros' => ['protein' => 18, 'carbs' => 30, 'fat' => 26]]);

    (new EstimateNutrition($item))->handle(app(GeminiService::class), app(ChargeAiCredit::class));

    $item->refresh();

    expect($item->calories)->toBe(450)
        ->and($item->macros)->toBe(['protein' => 18, 'carbs' => 30, 'fat' => 26])
        ->and($item->calorie_source)->toBe(ContentSource::Ai)
        ->and(AiUsageLog::withoutGlobalScopes()->where('restaurant_id', $item->restaurant_id)->count())->toBe(1);

    $log = AiUsageLog::withoutGlobalScopes()->first();
    expect($log->feature)->toBe(AiFeature::EstimateNutrition)
        ->and($log->tokens_in)->toBe(120)
        ->and($log->tokens_out)->toBe(30);
});

it('never overwrites a human-authored value', function () {
    $item = aiItem(ContentSource::Manual);
    fakeGemini(['calories' => 450]);

    (new EstimateNutrition($item))->handle(app(GeminiService::class), app(ChargeAiCredit::class));

    expect($item->fresh()->calories)->toBe(999) // untouched
        ->and(AiUsageLog::withoutGlobalScopes()->count())->toBe(0); // no call made
});

it('does not dispatch when the plan has no AI credits, surfacing an upgrade', function () {
    Bus::fake();
    $item = aiItem(aiCredits: 0); // Starter-like: no credits

    expect(fn () => app(EnrichMenuItem::class)->handle($item, AiFeature::EstimateNutrition))
        ->toThrow(AiCreditsExhaustedException::class);

    Bus::assertNotDispatchedSync(EstimateNutrition::class);
});

it('runs enrichment synchronously when credits remain', function () {
    Bus::fake();
    $item = aiItem(aiCredits: 500);

    app(EnrichMenuItem::class)->handle($item, AiFeature::EstimateNutrition);

    Bus::assertDispatchedSync(EstimateNutrition::class);
});

it('populates the value in the editor when the owner clicks generate', function () {
    $this->seed(RoleSeeder::class);
    $item = aiItem();
    fakeGemini(['calories' => 380, 'macros' => ['protein' => 12, 'carbs' => 40, 'fat' => 15]]);
    $owner = User::factory()->forRestaurant($item->restaurant)->role('owner')->create();

    Livewire::actingAs($owner)->test('menu-builder')
        ->call('enrich', $item->id, 'estimate_nutrition')
        ->assertHasNoErrors();

    expect($item->fresh()->calories)->toBe(380);
});

it('generates from the edit modal and pulls the value into the form', function () {
    $this->seed(RoleSeeder::class);
    $item = aiItem();
    fakeGemini(['description' => 'Creamy, rich and mildly spiced.']);
    $owner = User::factory()->forRestaurant($item->restaurant)->role('owner')->create();

    Livewire::actingAs($owner)->test('menu-builder')
        ->call('editItem', $item->id)
        ->call('enrichEditing', 'generate_description')
        ->assertHasNoErrors()
        ->assertSet('itemDescEn', 'Creamy, rich and mildly spiced.');

    expect($item->fresh()->description['en'])->toBe('Creamy, rich and mildly spiced.');
});

it('marks a form-saved description as human-authored so AI will not overwrite it', function () {
    $this->seed(RoleSeeder::class);
    $item = aiItem();
    $owner = User::factory()->forRestaurant($item->restaurant)->role('owner')->create();

    Livewire::actingAs($owner)->test('menu-builder')
        ->call('editItem', $item->id)
        ->set('itemDescEn', 'Chef-written description')
        ->call('saveItem');

    expect($item->fresh()->description_source)->toBe(ContentSource::Manual);
});

it('retries a 429 rather than failing', function () {
    $item = aiItem();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 429)]);

    expect(fn () => (new EstimateNutrition($item))->handle(app(GeminiService::class), app(ChargeAiCredit::class)))
        ->toThrow(GeminiRateLimitException::class); // a retryable throw — the queue backs off and retries

    expect((new EstimateNutrition($item))->backoff())->toBe([10, 30, 60, 120]);
});
