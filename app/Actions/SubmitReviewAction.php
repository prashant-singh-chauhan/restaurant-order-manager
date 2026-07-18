<?php

namespace App\Actions;

use App\Events\LowRatingFlagged;
use App\Exceptions\AiCreditsExhaustedException;
use App\Jobs\AnalyzeReviewSentiment;
use App\Models\MenuItem;
use App\Models\Review;
use App\Models\TableSession;
use App\Services\ChargeAiCredit;
use App\Services\MenuService;
use Illuminate\Validation\ValidationException;

/**
 * Records a verified-visit review against a session. A rating of 3 or below is
 * kept private and pings reception (a save, not a public airing); 4+ is public.
 * Per-dish reviews re-denormalise the item's rating so the menu leaderboard and
 * social proof stay correct without an aggregate query on every menu read.
 */
class SubmitReviewAction
{
    /** Reviews are accepted up to this long after a session closes (spec §5.6). */
    private const WINDOW_HOURS = 48;

    /**
     * @param  array<int, string>  $photos
     */
    public function handle(
        TableSession $session,
        int $rating,
        ?string $comment = null,
        array $photos = [],
        ?int $itemId = null,
    ): Review {
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => __('A rating must be between 1 and 5 stars.')]);
        }

        $this->assertWithinWindow($session);

        // A per-dish review must be for a dish actually on this restaurant's menu.
        if ($itemId !== null) {
            $onMenu = MenuItem::withoutGlobalScopes()
                ->where('restaurant_id', $session->restaurant_id)
                ->whereKey($itemId)
                ->exists();

            abort_unless($onMenu, 422, 'That dish is not on this menu.');
        }

        $review = Review::create([
            'restaurant_id' => $session->restaurant_id,
            'session_id' => $session->id,
            'item_id' => $itemId,
            'rating' => $rating,
            'comment' => $comment,
            'photos' => $photos ?: null,
            'sentiment' => null, // Phase 10 populates
            'is_public' => $rating >= 4,
        ]);

        if ($itemId !== null) {
            $this->denormaliseItemRating($itemId);
        }

        if ($rating <= 3) {
            LowRatingFlagged::dispatch($review);
        }

        $this->maybeAnalyseSentiment($review);

        return $review;
    }

    /**
     * Queue AI sentiment analysis for a commented review — background enrichment,
     * so a plan without AI or credits simply skips it (never a hard failure).
     */
    private function maybeAnalyseSentiment(Review $review): void
    {
        if (blank($review->comment) || ! $review->restaurant->hasFeature('ai')) {
            return;
        }

        try {
            app(ChargeAiCredit::class)->ensureAvailable($review->restaurant);
        } catch (AiCreditsExhaustedException) {
            return;
        }

        AnalyzeReviewSentiment::dispatch($review);
    }

    private function assertWithinWindow(TableSession $session): void
    {
        $closedAt = $session->closed_at;

        if ($closedAt !== null && $closedAt->lt(now()->subHours(self::WINDOW_HOURS))) {
            throw ValidationException::withMessages([
                'session' => __('The review window for this visit has closed.'),
            ]);
        }
    }

    private function denormaliseItemRating(int $itemId): void
    {
        $stats = Review::withoutGlobalScopes()
            ->where('item_id', $itemId)
            ->selectRaw('AVG(rating) AS avg_rating, COUNT(*) AS total')
            ->first();

        MenuItem::withoutGlobalScopes()->whereKey($itemId)->update([
            'rating_avg' => round((float) $stats->avg_rating, 2),
            'rating_count' => (int) $stats->total,
        ]);

        // Refresh the cached menu so the new rating shows on the leaderboard.
        $restaurantId = MenuItem::withoutGlobalScopes()->whereKey($itemId)->value('restaurant_id');

        if ($restaurantId !== null) {
            app(MenuService::class)->invalidateFor((int) $restaurantId);
        }
    }
}
