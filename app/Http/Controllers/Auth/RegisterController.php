<?php

namespace App\Http\Controllers\Auth;

use App\Actions\CreateTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Public self-serve signup: a restaurant registers itself onto a 14-day trial.
 * Creates the tenant (restaurant + first outlet + owner) via CreateTenant and
 * signs the owner straight in. The `guest` middleware lives on the routes.
 */
class RegisterController extends Controller
{
    public function showRegistrationForm(): View
    {
        return view('auth.register');
    }

    public function register(Request $request, CreateTenant $createTenant): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        [, $owner] = $createTenant->handle(
            restaurantName: $validated['restaurant_name'],
            ownerName: $validated['name'],
            ownerEmail: $validated['email'],
            ownerPassword: $validated['password'],
            trial: true,
        );

        Auth::login($owner);

        return redirect()->route('dashboard');
    }
}
