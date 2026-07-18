<?php

namespace App\Events\Concerns;

/**
 * Routes an event's broadcast onto the dedicated `broadcasts` queue so a slow AI
 * or PDF job can never delay a bell ringing (spec Round 6.3). On this stack the
 * queue is the database driver; the isolation is by queue name, one worker each.
 */
trait OnBroadcastsQueue
{
    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
