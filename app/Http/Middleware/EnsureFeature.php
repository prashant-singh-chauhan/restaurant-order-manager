<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates a route behind a plan feature flag (e.g. `feature:kds`). Enforced
 * server-side — hiding the nav link is never enough. Super admins pass through.
 */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if ($user?->hasRole('super-admin')) {
            return $next($request);
        }

        abort_unless(
            $user?->restaurant?->hasFeature($feature) === true,
            403,
            'Your plan does not include this feature.',
        );

        return $next($request);
    }
}
