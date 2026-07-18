<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The super-admin kill switch plus the billing lock. Blocks any authenticated
 * staff member whose own account is deactivated, or whose restaurant has been
 * suspended by the platform; and when the subscription is past_due/canceled it
 * funnels every staff page to the billing screen so the only way forward is to
 * fix payment. Super admins (no restaurant) pass through — they flip the switch.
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

            if ($restaurant !== null) {
                if (! $restaurant->is_active) {
                    abort(403, 'This restaurant has been suspended.');
                }

                // Billing lock: a lapsed subscription can only reach the billing
                // page (to fix it). The action-layer gate is the hard guarantee;
                // this is the page-level funnel.
                if (! $restaurant->subscriptionAllowsWrites() && ! $request->routeIs('billing')) {
                    return redirect()->route('billing');
                }
            }
        }

        return $next($request);
    }
}
