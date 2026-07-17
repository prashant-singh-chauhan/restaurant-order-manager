<?php

namespace App\Enums;

/**
 * Which preparation station a category's items route to on the kitchen display
 * (Phase 5). Set on the category now so KDS routing is a data lookup later.
 */
enum Station: string
{
    case Kitchen = 'kitchen';
    case Bar = 'bar';
}
