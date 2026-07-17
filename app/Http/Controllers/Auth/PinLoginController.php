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
 * it. Phase 9's subdomain routing will supply the restaurant implicitly; until
 * then it is entered as a slug (no tenant enumeration).
 */
class PinLoginController extends Controller
{
    public function showPinForm(): View
    {
        return view('auth.pin');
    }

    public function pinLogin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant' => ['required', 'string'],
            'pin' => ['required', 'digits:4'],
        ]);

        $restaurant = Restaurant::query()
            ->where('is_active', true)
            ->where('slug', $validated['restaurant'])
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
}
