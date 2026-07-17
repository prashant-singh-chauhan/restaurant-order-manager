<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The super-admin kill switch. Blocks any authenticated staff member whose own
 * account is deactivated, or whose restaurant has been suspended by the
 * platform. Super admins (no restaurant) pass through — they are the ones who
 * flip the switch.
 */
class EnsureActiveRestaurant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            if (! $user->is_active) {
                abort(403, 'Your account has been deactivated.');
            }

            $restaurant = $user->restaurant; // null for super admins

            if ($restaurant !== null && ! $restaurant->is_active) {
                abort(403, 'This restaurant has been suspended.');
            }
        }

        return $next($request);
    }
}
