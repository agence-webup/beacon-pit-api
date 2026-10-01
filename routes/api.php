<?php

use App\Http\Controllers\PixelArtController;
use App\Http\Middleware\EnsurePixelArtToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::post('/pixel-art', [PixelArtController::class, 'store'])
    ->middleware(EnsurePixelArtToken::class);
