<?php

namespace App\Jobs;

use App\Enums\AiFeature;
use App\Models\Review;
use App\Services\ChargeAiCredit;
use App\Services\GeminiService;
use Carbon\CarbonImmutable;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Extracts sentiment + topics from a review's comment via Gemini, into
 * `reviews.sentiment`. Feeds the owner's insights dashboard. Runs on the `ai`
 * queue with 429 backoff; a review with no comment is never analysed.
 */
class AnalyzeReviewSentiment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Review $review)
    {
        $this->onQueue('ai');
    }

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
        $review = $this->review->fresh();

        if ($review === null || blank($review->comment)) {
            return;
        }

        $result = $gemini->generateJson(
            "Analyse this {$review->rating}-star restaurant review and return its overall sentiment, "
                ."the topics it mentions (e.g. food, service, ambience, price, cleanliness), and a one-line summary.\n\n"
                .'Review: '.$review->comment,
            [
                'type' => 'object',
                'properties' => [
                    'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative']],
                    'topics' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'summary' => ['type' => 'string'],
                ],
                'required' => ['sentiment', 'topics'],
            ],
        );

        $review->update(['sentiment' => $result['data']]);

        $credits->record($review->restaurant, AiFeature::AnalyzeSentiment, $result['model'], $result['tokens_in'], $result['tokens_out'], $review);
    }
}
