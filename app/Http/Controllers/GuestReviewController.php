<?php

namespace App\Http\Controllers;

use App\Actions\SubmitReviewAction;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\MenuItem;
use App\Models\SessionDevice;
use App\Models\TableSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The verified-visit review surface. Unlike the ordering API this must keep
 * working after the session closes (spec §5.6), so it resolves the session from
 * the device token directly — the standard guest middleware drops closed sessions.
 * The 48h window itself is enforced in {@see SubmitReviewAction}.
 */
class GuestReviewController extends Controller
{
    public function show(Request $request): View
    {
        $session = $this->resolveReviewableSession($request);
        $session->load('table', 'restaurant', 'orders.items.menuItem');

        // The distinct dishes on this tab — the guest may rate each.
        $items = $session->orders
            ->flatMap->items
            ->filter(fn ($line) => $line->menuItem !== null)
            ->unique('item_id')
            ->values()
            ->map(fn ($line) => ['uuid' => $line->menuItem->uuid, 'name' => $line->item_name_snapshot]);

        return view('guest.review', [
            'session' => $session,
            'items' => $items,
        ]);
    }

    public function store(Request $request, SubmitReviewAction $action): JsonResponse
    {
        $session = $this->resolveReviewableSession($request);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:4'],
            'photos.*' => ['string'],
            'item_reviews' => ['nullable', 'array'],
            'item_reviews.*.item_uuid' => ['required', 'uuid'],
            'item_reviews.*.rating' => ['required', 'integer', 'between:1,5'],
        ]);

        $overall = $action->handle(
            $session,
            $validated['rating'],
            $validated['comment'] ?? null,
            $validated['photos'] ?? [],
        );

        foreach ($validated['item_reviews'] ?? [] as $itemReview) {
            $item = MenuItem::withoutGlobalScopes()
                ->where('restaurant_id', $session->restaurant_id)
                ->where('uuid', $itemReview['item_uuid'])
                ->first();

            if ($item !== null) {
                $action->handle($session, $itemReview['rating'], itemId: $item->id);
            }
        }

        $googleUrl = data_get($session->restaurant->settings, 'google_review_url');

        return response()->json([
            'status' => 'thanks',
            'is_public' => $overall->is_public,
            // Only nudge to the public wall on a happy visit; low ratings stay private.
            'google_review_url' => $overall->rating >= 4 ? $googleUrl : null,
        ], 201);
    }

    /**
     * Resolve the session from the device token alone — works even after close.
     */
    private function resolveReviewableSession(Request $request): TableSession
    {
        $token = $request->cookie(ResolveGuestSession::COOKIE);

        abort_unless(is_string($token) && $token !== '', 403);

        $session = SessionDevice::where('token_hash', hash('sha256', $token))->first()?->session;

        abort_unless($session instanceof TableSession, 403);

        return $session;
    }
}
