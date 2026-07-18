<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Events\TableOccupied;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opens a fresh guest session on a table and authorises the opening device.
 * Returns the session and the raw device token — the caller sets it as an
 * HTTP-only cookie; the server keeps only its hash.
 */
class OpenTableSessionAction
{
    /**
     * @return array{0: TableSession, 1: string} [session, rawToken]
     */
    public function handle(Table $table, ?int $openedBy = null): array
    {
        $token = Str::random(64);

        $session = DB::transaction(function () use ($table, $openedBy, $token) {
            $session = TableSession::create([
                'restaurant_id' => $table->restaurant_id,
                'table_id' => $table->id,
                'status' => SessionStatus::Open,
                'share_code' => (string) random_int(1000, 9999),
                'opened_by' => $openedBy,
                'last_activity_at' => now(),
            ]);

            $session->devices()->create(['token_hash' => hash('sha256', $token)]);

            $table->update(['status' => TableStatus::Occupied]);

            return $session;
        });

        TableOccupied::dispatch($session);

        return [$session, $token];
    }
}
