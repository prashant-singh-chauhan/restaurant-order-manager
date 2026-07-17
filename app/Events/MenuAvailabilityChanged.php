<?php

namespace App\Events;

use App\Models\MenuItem;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when an item's availability flips (e.g. sold out mid-service).
 *
 * Stub for now — Phase 5 makes this `ShouldBroadcast` on the `broadcasts` queue
 * so an already-open guest menu greys the item out live. Kept as a plain event
 * so the menu builder can dispatch it today without a broadcast dependency.
 */
class MenuAvailabilityChanged
{
    use Dispatchable;

    public function __construct(public MenuItem $item) {}
}
