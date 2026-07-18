<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Policies\MenuCategoryPolicy;
use App\Policies\MenuItemPolicy;
use App\Policies\OutletPolicy;
use App\Policies\RestaurantPolicy;
use App\Policies\TablePolicy;
use App\Policies\UserPolicy;
use App\Services\Payments\RazorpayGateway;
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
        // The one payment provider, resolved from config. Bound behind the
        // contract so the payment core never names Razorpay and tests can swap it.
        $this->app->singleton(PaymentGateway::class, function (): RazorpayGateway {
            return new RazorpayGateway(
                key: (string) config('services.razorpay.key'),
                secret: (string) config('services.razorpay.secret'),
                webhookSecret: (string) config('services.razorpay.webhook_secret'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Restaurant::class, RestaurantPolicy::class);
        Gate::policy(Outlet::class, OutletPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(MenuCategory::class, MenuCategoryPolicy::class);
        Gate::policy(MenuItem::class, MenuItemPolicy::class);
        Gate::policy(Table::class, TablePolicy::class);

        // PIN login is a 4-digit secret — brute-forceable in seconds without a
        // throttle. Limit per IP, and per restaurant+PIN, so a shared outlet IP
        // does not let one bad actor exhaust the whole floor's attempts.
        RateLimiter::for('pin-login', function (Request $request) {
            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('pin:'.$request->input('restaurant').':'.$request->input('pin')),
            ];
        });

        // Guest order rounds: 10/hour per session (spec §7). Keyed by the
        // cookie-resolved session so one table can't flood the kitchen.
        RateLimiter::for('guest-orders', function (Request $request) {
            $session = $request->attributes->get('guestSession');

            return Limit::perHour(10)->by('session:'.($session?->id ?? $request->ip()));
        });
    }
}
