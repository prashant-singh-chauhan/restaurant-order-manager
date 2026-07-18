<?php

namespace App\Enums;

/**
 * Lifecycle of a guest table session. Writes (new order rounds) are only
 * accepted while Open; BillRequested freezes the tab; Closed ends it.
 */
enum SessionStatus: string
{
    case Open = 'open';
    case BillRequested = 'bill_requested';
    case Closed = 'closed';
}
