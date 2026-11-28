<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\SpecialController;
use Illuminate\Support\Facades\Route;

/*
| Kh-aaja API, version 1. Every route here starts with /api/v1.
| The website keeps its own session login; this API uses Sanctum tokens.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Public: no token needed. At most 60 requests a minute per visitor.
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('shops', [ShopController::class, 'index'])->name('shops.index');
        Route::get('shops/{shop}', [ShopController::class, 'show'])->name('shops.show');
        Route::get('specials', [SpecialController::class, 'index'])->name('specials.index');
        Route::post('shops/{shop}/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('reservations/{reservation:public_token}', [ReservationController::class, 'show'])->name('reservations.show');
    });

    // Login: at most 6 attempts a minute per visitor, to stop password guessing.
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->name('register');
        Route::post('login', [AuthController::class, 'login'])->name('login');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    });
});
