<?php

namespace App\Console\Commands;

use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Models\TableSession;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class ExpireStaleSessions extends Command
{
    protected $signature = 'sessions:expire-stale {--minutes=180}';

    protected $description = 'Close guest sessions idle past the threshold and free their tables.';

    public function handle(): int
    {
        $threshold = now()->subMinutes((int) $this->option('minutes'));
        $closed = 0;

        TableSession::withoutGlobalScopes()
            ->whereIn('status', [SessionStatus::Open->value, SessionStatus::BillRequested->value])
            ->where('last_activity_at', '<', $threshold)
            ->with('table')
            ->chunkById(100, function (Collection $sessions) use (&$closed) {
                foreach ($sessions as $session) {
                    $session->update(['status' => SessionStatus::Closed, 'closed_at' => now()]);
                    $session->table?->update(['status' => TableStatus::Free]);
                    $closed++;
                }
            });

        $this->info("Closed {$closed} stale session(s).");

        return self::SUCCESS;
    }
}
