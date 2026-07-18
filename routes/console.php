<?php

use App\Jobs\ReconcilePayments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sessions:expire-stale')->everyThirtyMinutes();

// Recover payments whose webhook never landed. withoutOverlapping keeps a slow
// sweep from stacking — one worker per queue on this MariaDB 10.4 stack.
Schedule::job(new ReconcilePayments)->everyTwoMinutes()->withoutOverlapping();
