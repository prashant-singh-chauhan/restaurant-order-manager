<?php

use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Gateway webhooks: stateless, no CSRF, no session. Authenticity is the HMAC the
// controller verifies before parsing; the throttle blunts a flood of forgeries.
Route::post('/webhooks/razorpay', [PaymentWebhookController::class, 'razorpay'])
    ->middleware('throttle:120,1')
    ->name('webhooks.razorpay');
