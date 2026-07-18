<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PinLoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuestApiController;
use App\Http\Controllers\GuestReviewController;
use App\Http\Controllers\GuestSessionController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\TableQrController;
use App\Http\Controllers\TableScanController;
use App\Http\Controllers\TenantHomeController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

// Tenant subdomains: {slug}.dinesync.app → the restaurant's public landing.
// Unknown/suspended slug → 404 (see the controller).
Route::domain('{slug}.'.config('app.tenant_domain'))->group(function () {
    Route::get('/', [TenantHomeController::class, 'show'])->name('tenant.home');
});

Route::get('/', function () {
    // A public marketing page must never 500 — degrade to no pricing if the DB is
    // unavailable (e.g. before the first migrate).
    $plans = rescue(
        fn () => Plan::where('is_active', true)->orderBy('price_monthly')->get(),
        collect(),
        report: false,
    );

    return view('welcome', ['plans' => $plans]);
})->name('home');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact');

// Guest surfaces. Every route resolves the session from the device cookie only
// (guest.session) — a client-supplied session id is never trusted.
Route::middleware('guest.session')->group(function () {
    // `signed` proves the URL is untampered; the controller's version check
    // proves the QR has not been rotated. Bound by the table's public UUID.
    Route::get('/t/{table}', [TableScanController::class, 'scan'])->middleware('signed')->name('table.scan');

    Route::get('/g', [GuestSessionController::class, 'show'])->name('guest.session');
    Route::get('/g/join/{table}', [GuestSessionController::class, 'join'])->name('guest.join');
    Route::post('/g/join/{table}', [GuestSessionController::class, 'storeJoin'])
        ->middleware('throttle:10,1')
        ->name('guest.join.store');

    // Guest API v1 — cookie-resolved session only, no session id in any route.
    Route::prefix('api/guest')->group(function () {
        Route::get('/menu', [GuestApiController::class, 'menu'])->name('guest.api.menu');
        Route::get('/session', [GuestApiController::class, 'session'])->name('guest.api.session');
        Route::get('/session/rounds', [GuestApiController::class, 'rounds'])->name('guest.api.rounds');
        Route::post('/session/rounds', [GuestApiController::class, 'placeRound'])
            ->middleware('throttle:guest-orders')
            ->name('guest.api.rounds.store');
        Route::post('/service', [GuestApiController::class, 'requestService'])
            ->middleware('throttle:6,1')
            ->name('guest.api.service');
        Route::post('/bill', [GuestApiController::class, 'requestBill'])
            ->middleware('throttle:6,1')
            ->name('guest.api.bill');
        Route::post('/payment/intent', [GuestApiController::class, 'paymentIntent'])
            ->middleware('throttle:6,1')
            ->name('guest.api.payment.intent');
        Route::post('/assistant', [GuestApiController::class, 'assistant'])
            ->middleware('throttle:20,1')
            ->name('guest.api.assistant');
        Route::post('/upsell', [GuestApiController::class, 'upsell'])
            ->middleware('throttle:30,1')
            ->name('guest.api.upsell');
    });
});

// Verified-visit reviews. Deliberately outside `guest.session` — a review is
// allowed up to 48h after the tab closes, and that middleware drops closed
// sessions. The controller resolves the session from the device token instead.
Route::get('/g/review', [GuestReviewController::class, 'show'])->name('guest.review');
Route::post('/api/guest/reviews', [GuestReviewController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('guest.api.reviews');

// Guest auth surfaces. Middleware lives on the routes (Laravel 13 removed the
// controller-constructor middleware method).
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);

    Route::get('/pin', [PinLoginController::class, 'showPinForm'])->name('pin.login');
    Route::post('/pin', [PinLoginController::class, 'pinLogin'])->middleware('throttle:pin-login');

    // Public self-serve restaurant signup (14-day trial).
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:6,1');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Impersonation lives under plain `auth` (not the billing lock), so an admin can
// always drop back out of a locked tenant.
Route::middleware('auth')->group(function () {
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])->name('impersonate.start');
    Route::post('/impersonate-stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
});

// Staff area. active.restaurant is the super-admin kill switch; each dashboard
// is gated to its role so a role cannot reach another's.
Route::middleware(['auth', 'active.restaurant'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Billing / plan status. Reachable even while the subscription is locked so
    // the owner can resubscribe (excluded from the lock in EnsureActiveRestaurant).
    Route::get('/billing', function () {
        $restaurant = auth()->user()->restaurant?->load('plan', 'subscription.plan');

        return view('billing', [
            'restaurant' => $restaurant,
            'plans' => Plan::where('is_active', true)->orderBy('price_monthly')->get(),
        ]);
    })->name('billing');

    // Void requires a manager PIN in the request, so any staff device may call it.
    Route::post('/billing/items/{item}/void', [BillingController::class, 'voidItem'])
        ->middleware('throttle:10,1')
        ->name('billing.items.void');

    Route::middleware('role:owner|receptionist')->group(function () {
        Route::get('/billing/{invoice}/pdf', [BillingController::class, 'pdf'])->name('billing.pdf');
        Route::get('/billing/{invoice}/thermal', [BillingController::class, 'thermal'])->name('billing.thermal');
    });

    Route::view('/onboarding', 'onboarding')->middleware('role:owner')->name('onboarding');
    Route::view('/menu', 'menu')->middleware('role:owner')->name('menu');
    Route::view('/coupons', 'coupons')->middleware('role:owner')->name('coupons');
    Route::view('/reviews', 'reviews')->middleware('role:owner')->name('reviews');
    Route::view('/analytics', 'analytics')->middleware('role:owner')->name('analytics');
    Route::view('/outlets', 'outlets')->middleware('role:owner')->name('outlets');
    Route::view('/staff', 'staff')->middleware('role:owner')->name('staff');

    Route::middleware('role:owner')->group(function () {
        Route::view('/tables', 'tables')->name('tables');
        Route::get('/reports/z', [BillingController::class, 'zReport'])->name('reports.z');
        Route::get('/privacy', [PrivacyController::class, 'show'])->name('privacy');
        Route::post('/privacy/export', [PrivacyController::class, 'export'])->name('privacy.export');
        Route::post('/privacy/forget', [PrivacyController::class, 'forget'])->name('privacy.forget');
        Route::post('/tables/bulk', [TableController::class, 'bulkStore'])->name('tables.bulk');
        Route::get('/tables/qr-sheet.pdf', [TableQrController::class, 'sheet'])->name('tables.qr.sheet');
        Route::get('/tables/{table}/qr.svg', [TableQrController::class, 'svg'])->name('tables.qr.svg');
        Route::get('/tables/{table}/tent-card.pdf', [TableQrController::class, 'tentCard'])->name('tables.qr.tent');
        Route::post('/tables/{table}/regenerate', [TableQrController::class, 'regenerate'])->name('tables.qr.regenerate');
    });

    Route::view('/owner', 'dashboards.owner')->middleware('role:owner')->name('dashboard.owner');
    Route::view('/reception', 'dashboards.reception')->middleware('role:receptionist')->name('dashboard.reception');
    Route::view('/kitchen', 'dashboards.kitchen')->middleware(['role:kitchen', 'feature:kds'])->name('dashboard.kitchen');
    Route::view('/waiter', 'dashboards.waiter')->middleware('role:waiter')->name('dashboard.waiter');
    Route::view('/admin', 'dashboards.admin')->middleware('role:super-admin')->name('dashboard.admin');
});
