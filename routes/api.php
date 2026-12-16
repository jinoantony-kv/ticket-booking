<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DevPaymentSimulationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\WaitlistController;
use App\Http\Middleware\VerifyPaymentWebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/login', [AuthController::class, 'login']);

Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware(VerifyPaymentWebhookSignature::class)
    ->name('webhooks.payments');

Route::group(['middleware' => ['auth:sanctum']], function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::delete('/tokens/{token}', [AuthController::class, 'revokeToken']);

    Route::post('/events', [EventController::class, 'store']);
    Route::put('/events/{event}', [EventController::class, 'update']);
    Route::patch('/events/{event}/publish', [EventController::class, 'publish']);
    Route::get('/events', [EventController::class, 'get']);

    Route::post('/events/{event}/bookings', [BookingController::class, 'store']);
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::get('/bookings/{booking}', [BookingController::class, 'show']);
    Route::post('/bookings/{booking}/pay', [BookingController::class, 'pay']);
    Route::delete('/bookings/{booking}', [BookingController::class, 'destroy']);

    Route::get('/waitlist', [WaitlistController::class, 'index']);
    Route::post('/events/{event}/waitlist', [WaitlistController::class, 'store']);
    Route::delete('/waitlist/{waitlistEntry}', [WaitlistController::class, 'destroy']);
});

if (app()->environment(['local', 'testing'])) {
    Route::post('/dev/payments/{payment:provider_reference}/simulate', DevPaymentSimulationController::class)
        ->middleware('auth:sanctum');
}
