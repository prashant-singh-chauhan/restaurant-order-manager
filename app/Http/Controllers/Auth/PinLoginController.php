<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * PIN login for floor staff (waiter / kitchen). A 4-digit PIN identifies a user
 * within one restaurant. The route is throttled by the `pin-login` limiter
 * (AppServiceProvider) — a 4-digit secret is brute-forceable in seconds without
 * it. On a tenant subdomain ({slug}.dinesync.app) the restaurant is supplied
 * implicitly and the field is locked; on the bare domain it is typed as a slug.
 */
class PinLoginController extends Controller
{
    public function showPinForm(Request $request): View
    {
        $restaurant = $this->restaurantFromSubdomain($request);

        return view('auth.pin', [
            'lockedSlug' => $restaurant?->slug,
            'restaurantName' => $restaurant?->name,
        ]);
    }

    public function pinLogin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant' => ['required', 'string'],
            'pin' => ['required', 'digits:4'],
        ]);

        // The subdomain is authoritative when present — a tampered readonly field
        // can never switch tenants.
        $slug = $this->restaurantFromSubdomain($request)?->slug ?? $validated['restaurant'];

        $restaurant = Restaurant::query()
            ->where('is_active', true)
            ->where('slug', $slug)
            ->first();

        $user = $restaurant
            ? User::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('is_active', true)
                ->whereNotNull('pin')
                ->get()
                ->first(fn (User $candidate) => Hash::check($validated['pin'], $candidate->pin))
            : null;

        if ($user === null) {
            throw ValidationException::withMessages([
                'pin' => __('That PIN was not recognised for this restaurant.'),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Resolve the active restaurant from a `{slug}.dinesync.app` host, or null on
     * the bare domain / an unknown slug.
     */
    private function restaurantFromSubdomain(Request $request): ?Restaurant
    {
        $host = $request->getHost();
        $root = (string) config('app.tenant_domain');
        $suffix = '.'.$root;

        if ($root === '' || ! str_ends_with($host, $suffix)) {
            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        if ($slug === '') {
            return null;
        }

        return Restaurant::where('slug', $slug)->where('is_active', true)->first();
    }
}
