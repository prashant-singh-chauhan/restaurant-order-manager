<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-restaurant, per-fiscal-year invoice sequence. Always accessed with an
 * explicit restaurant_id under a row lock (see Invoice::nextNumber) — not
 * tenant-scoped, so numbering works from queue/console contexts too.
 */
#[Fillable(['restaurant_id', 'fiscal_year', 'next_no'])]
class InvoiceCounter extends Model
{
    //
}
