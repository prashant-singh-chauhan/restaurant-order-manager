<?php

namespace App\Providers;

use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\User;
use App\Policies\OutletPolicy;
use App\Policies\RestaurantPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Restaurant::class, RestaurantPolicy::class);
        Gate::policy(Outlet::class, OutletPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        // PIN login is a 4-digit secret — brute-forceable in seconds without a
        // throttle. Limit per IP, and per restaurant+PIN, so a shared outlet IP
        // does not let one bad actor exhaust the whole floor's attempts.
        RateLimiter::for('pin-login', function (Request $request) {
            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('pin:'.$request->input('restaurant').':'.$request->input('pin')),
            ];
        });
    }
}
