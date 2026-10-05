<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\ConsumptionReadingController;
use App\Http\Controllers\Api\DomoticsReadingController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\PixelArtController;
use App\Http\Middleware\EnsureAuthorizedSender;
use App\Support\SenderAbility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Every API request is rate limited ("senders" limiter): per key and per IP address, 429 beyond it.
Route::middleware('throttle:senders')->group(function () {
    Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
        return $request->user();
    });

    // Webhooks pushed by external systems. Each one authenticates with its own authorized sender token.
    Route::post('/pixel-art', [PixelArtController::class, 'store'])
        ->middleware(EnsureAuthorizedSender::class.':'.SenderAbility::PixelArt);

    Route::post('/orders', [OrderController::class, 'store'])
        ->middleware(EnsureAuthorizedSender::class.':'.SenderAbility::Orders);

    Route::middleware(EnsureAuthorizedSender::class.':'.SenderAbility::Alerts)->group(function () {
        Route::post('/alerts', [AlertController::class, 'store']);
        Route::post('/alerts/{externalId}/resolve', [AlertController::class, 'resolve']);
    });

    Route::post('/domotics', [DomoticsReadingController::class, 'store'])
        ->middleware(EnsureAuthorizedSender::class.':'.SenderAbility::Domotics);

    Route::post('/consumption', [ConsumptionReadingController::class, 'store'])
        ->middleware(EnsureAuthorizedSender::class.':'.SenderAbility::Consumption);
});
