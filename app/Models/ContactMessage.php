<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A lead from the public marketing site's contact form. Not tenant-scoped — it
 * exists before any restaurant does.
 */
#[Fillable(['name', 'email', 'restaurant_name', 'message', 'handled'])]
class ContactMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'handled' => 'boolean',
        ];
    }
}
