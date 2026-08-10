<?php

namespace App\Services;

use App\Models\LoyaltyAccount;
use App\Models\Restaurant;
use App\Models\TableSession;
use Illuminate\Support\Facades\DB;

/**
 * DPDP / GDPR data-subject tooling. `export` returns everything held about a
 * guest phone; `forget` anonymises the PII (session phone, review free-text,
 * loyalty identity) while **preserving invoices** — financial records must
 * survive a deletion request (a legal retention obligation).
 */
class GuestPrivacyService
{
    /**
     * @return array<string, mixed>
     */
    public function export(Restaurant $restaurant, string $phone): array
    {
        $sessions = TableSession::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('guest_phone', $phone)
            ->with(['table', 'orders.items', 'invoice', 'reviews'])
            ->get();

        $loyalty = LoyaltyAccount::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('phone', $phone)
            ->with('transactions')
            ->first();

        return [
            'exported_at' => now()->toIso8601String(),
            'restaurant' => $restaurant->name,
            'phone' => $phone,
            'loyalty' => $loyalty?->toArray(),
            'visits' => $sessions->map(fn (TableSession $s) => [
                'session_uuid' => $s->uuid,
                'table' => $s->table?->name,
                'opened_at' => $s->created_at?->toIso8601String(),
                'closed_at' => $s->closed_at?->toIso8601String(),
                'orders' => $s->orders->map(fn ($o) => [
                    'round' => $o->round_no,
                    'items' => $o->items->map(fn ($i) => [
                        'name' => $i->item_name_snapshot,
                        'qty' => $i->qty,
                        'unit_price' => $i->unit_price,
                    ])->all(),
                ])->all(),
                'invoice' => $s->invoice ? [
                    'invoice_no' => $s->invoice->invoice_no,
                    'total' => $s->invoice->total,
                    'paid_at' => $s->invoice->paid_at?->toIso8601String(),
                ] : null,
                'reviews' => $s->reviews->map(fn ($r) => [
                    'rating' => $r->rating,
                    'comment' => $r->comment,
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * Anonymise the guest's PII across sessions, reviews and loyalty. Invoices are
     * left intact — only the link (session.guest_phone) is severed.
     */
    public function forget(Restaurant $restaurant, string $phone): void
    {
        DB::transaction(function () use ($restaurant, $phone): void {
            $sessions = TableSession::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('guest_phone', $phone)
                ->get();

            foreach ($sessions as $session) {
                // Scrub free-text/photos on reviews (keep the rating — it's anonymous aggregate).
                // `sentiment` and `reply` are AI-derived from the comment and can quote or
                // paraphrase it, so they have to go with it.
                $session->reviews()->update([
                    'comment' => null,
                    'photos' => null,
                    'sentiment' => null,
                    'reply' => null,
                    'replied_at' => null,
                ]);
                // Sever the phone from the visit; the invoice it points to is untouched.
                $session->update(['guest_phone' => null]);
            }

            // Remove the loyalty identity entirely (its ledger cascades).
            LoyaltyAccount::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('phone', $phone)
                ->each(fn (LoyaltyAccount $account) => $account->delete());
        });
    }
}
