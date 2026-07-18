<?php

namespace App\Support;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Verifies a manager override PIN for sensitive floor actions (void, discount).
 * Returns the matching manager (owner/receptionist) of the restaurant, or null.
 * Only the PIN hash is stored, so a shared floor device can authorise without a
 * full login.
 */
class ManagerPin
{
    public static function verify(Restaurant $restaurant, ?string $pin): ?User
    {
        if (! is_string($pin) || $pin === '') {
            return null;
        }

        return User::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->whereNotNull('pin')
            ->role(['owner', 'receptionist'])
            ->get()
            ->first(fn (User $manager) => Hash::check($pin, $manager->pin));
    }
}
