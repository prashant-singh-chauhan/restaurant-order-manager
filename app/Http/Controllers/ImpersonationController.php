<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Super-admin impersonation. Every start is audited (money and data are visible
 * through it), and the original admin id is stashed in the session so the person
 * can always drop back out. Only a super admin may begin; anyone mid-impersonation
 * may end it (they are, at that point, the impersonated user).
 */
class ImpersonationController extends Controller
{
    public function start(User $user): RedirectResponse
    {
        abort_unless(Auth::user()?->hasRole('super-admin') === true, 403);
        abort_if(session()->has('impersonator_id'), 403, 'Already impersonating.');
        abort_if($user->hasRole('super-admin'), 403, 'Cannot impersonate another super admin.');

        // Audit before the identity switch, so the actor is the super admin.
        ActivityLog::record('impersonation.started', $user, [
            'impersonator_id' => Auth::id(),
            'target_email' => $user->email,
        ]);

        session(['impersonator_id' => Auth::id()]);
        Auth::login($user);

        return redirect()->route('dashboard');
    }

    public function stop(): RedirectResponse
    {
        $impersonatorId = session()->pull('impersonator_id');

        abort_if($impersonatorId === null, 403, 'Not impersonating.');

        // Resolve without the tenant scope: the impersonated user (a tenant) would
        // otherwise scope the super admin (restaurant_id null) out of the lookup.
        $impersonator = User::withoutGlobalScopes()->findOrFail($impersonatorId);

        Auth::login($impersonator);

        return redirect()->route('dashboard.admin');
    }
}
