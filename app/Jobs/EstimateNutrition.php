<?php

namespace App\Jobs;

use App\Enums\AiFeature;
use App\Enums\ContentSource;
use App\Events\MenuItemEnriched;
use App\Models\MenuItem;
use App\Services\ChargeAiCredit;
use App\Services\GeminiService;
use Carbon\CarbonImmutable;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Estimates calories + macros for a dish via Gemini. Runs on the `ai` queue so a
 * slow model never delays the kitchen. A human-authored value is never
 * overwritten (calorie_source = manual), and a 429 is retried with backoff
 * rather than failed.
 */
class EstimateNutrition implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public MenuItem $item)
    {
        $this->onQueue('ai');
    }

    /**
     * Retry 429s for up to 10 minutes with growing backoff.
     */
    public function retryUntil(): DateTime
    {
        return CarbonImmutable::now()->addMinutes(10)->toDateTime();
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(GeminiService $gemini, ChargeAiCredit $credits): void
    {
        $item = $this->item->fresh();

        if ($item === null || $item->calorie_source === ContentSource::Manual) {
            return; // gone, or human-authored — humans win
        }

        $result = $gemini->generateJson(
            "Estimate the nutrition for one serving of \"{$item->translate('name')}\". "
                .'Return integer calories and grams of protein, carbs and fat.',
            [
                'type' => 'object',
                'properties' => [
                    'calories' => ['type' => 'integer'],
                    'macros' => [
                        'type' => 'object',
                        'properties' => [
                            'protein' => ['type' => 'number'],
                            'carbs' => ['type' => 'number'],
                            'fat' => ['type' => 'number'],
                        ],
                    ],
                ],
                'required' => ['calories'],
            ],
        );

        $item->update([
            'calories' => $result['data']['calories'] ?? null,
            'macros' => $result['data']['macros'] ?? null,
            'calorie_source' => ContentSource::Ai,
        ]);

        $credits->record($item->restaurant, AiFeature::EstimateNutrition, $result['model'], $result['tokens_in'], $result['tokens_out'], $item);

        MenuItemEnriched::dispatch($item, 'calories');
    }
}
