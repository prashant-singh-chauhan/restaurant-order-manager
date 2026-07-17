<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Routes an authenticated staff member to their role's home. This is the single
 * source of the role → landing-page mapping; login redirects here.
 */
class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();

        $route = match (true) {
            $user->hasRole('super-admin') => 'dashboard.admin',
            $user->hasRole('owner') => 'dashboard.owner',
            $user->hasRole('receptionist') => 'dashboard.reception',
            $user->hasRole('kitchen') => 'dashboard.kitchen',
            $user->hasRole('waiter') => 'dashboard.waiter',
            default => null,
        };

        abort_if($route === null, 403, 'No role is assigned to this account.');

        return redirect()->route($route);
    }
}
