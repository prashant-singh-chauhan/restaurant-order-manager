<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | Session login for staff (email + password). Uses laravel/ui's
    | AuthenticatesUsers trait for the attempt + throttle plumbing. The `guest`
    | / `auth` middleware are applied on the routes (Laravel 13 removed the
    | controller-constructor `middleware()` method), not in a constructor.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to send users after login — the role router redirects onward.
     *
     * @var string
     */
    protected $redirectTo = '/dashboard';

    /**
     * Only active accounts may authenticate. A deactivated user cannot log in
     * even with the correct password (the restaurant-level kill switch is
     * enforced per-request by EnsureActiveRestaurant).
     *
     * @return array<string, mixed>
     */
    protected function credentials(Request $request): array
    {
        return array_merge(
            $request->only($this->username(), 'password'),
            ['is_active' => true],
        );
    }
}
