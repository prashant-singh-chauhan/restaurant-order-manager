<?php

namespace App\Enums;

/**
 * What a guest is asking for when they tap a service button (spec §3.15).
 */
enum ServiceRequestType: string
{
    case Waiter = 'waiter';
    case Water = 'water';
    case Cutlery = 'cutlery';
    case Cleanup = 'cleanup';
}
