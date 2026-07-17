<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PinLoginController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Guest auth surfaces. Middleware lives on the routes (Laravel 13 removed the
// controller-constructor middleware method).
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);

    Route::get('/pin', [PinLoginController::class, 'showPinForm'])->name('pin.login');
    Route::post('/pin', [PinLoginController::class, 'pinLogin'])->middleware('throttle:pin-login');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Staff area. active.restaurant is the super-admin kill switch; each dashboard
// is gated to its role so a role cannot reach another's.
Route::middleware(['auth', 'active.restaurant'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::view('/onboarding', 'onboarding')->middleware('role:owner')->name('onboarding');
    Route::view('/menu', 'menu')->middleware('role:owner')->name('menu');

    Route::view('/owner', 'dashboards.owner')->middleware('role:owner')->name('dashboard.owner');
    Route::view('/reception', 'dashboards.reception')->middleware('role:receptionist')->name('dashboard.reception');
    Route::view('/kitchen', 'dashboards.kitchen')->middleware('role:kitchen')->name('dashboard.kitchen');
    Route::view('/waiter', 'dashboards.waiter')->middleware('role:waiter')->name('dashboard.waiter');
    Route::view('/admin', 'dashboards.admin')->middleware('role:super-admin')->name('dashboard.admin');
});
