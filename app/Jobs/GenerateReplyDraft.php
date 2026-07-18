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
 * Drafts a warm, professional reply to a review via Gemini, into `reviews.reply`.
 * It is a DRAFT only — `replied_at` stays null until a human publishes it, so AI
 * never speaks to a guest unreviewed (guide Round 9 rule 3).
 */
class GenerateReplyDraft implements ShouldQueue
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

        if ($review === null || $review->replied_at !== null) {
            return; // already answered by a human
        }

        $result = $gemini->generateJson(
            'Write a warm, professional, non-defensive reply (max 60 words) from the restaurant to this '
                ."{$review->rating}-star review. Do not offer refunds or make promises.\n\nReview: ".($review->comment ?? '(no comment)'),
            [
                'type' => 'object',
                'properties' => ['reply' => ['type' => 'string']],
                'required' => ['reply'],
            ],
        );

        // Draft only — replied_at stays null until a human publishes it.
        $review->update(['reply' => $result['data']['reply'] ?? null]);

        $credits->record($review->restaurant, AiFeature::GenerateReplyDraft, $result['model'], $result['tokens_in'], $result['tokens_out'], $review);
    }
}
