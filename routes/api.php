<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Owner\BoardController as OwnerBoardController;
use App\Http\Controllers\Api\V1\Owner\ReservationController as OwnerReservationController;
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

    // Owner: a token from login, and the shop_owner role (checked in OwnerController).
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('owner')->name('owner.')->group(function () {
        // Reservations inbox
        Route::get('reservations', [OwnerReservationController::class, 'index'])->name('reservations.index');
        Route::post('reservations/{id}/confirm', [OwnerReservationController::class, 'confirm'])->whereNumber('id')->name('reservations.confirm');
        Route::post('reservations/{id}/decline', [OwnerReservationController::class, 'decline'])->whereNumber('id')->name('reservations.decline');
        Route::post('reservations/{id}/collected', [OwnerReservationController::class, 'collected'])->whereNumber('id')->name('reservations.collected');

        // Today's board
        Route::get('board', [OwnerBoardController::class, 'show'])->name('board.show');
        Route::patch('items/{id}/today', [OwnerBoardController::class, 'update'])->whereNumber('id')->name('items.today');
        Route::post('board/copy-yesterday', [OwnerBoardController::class, 'copyYesterday'])->name('board.copy-yesterday');
        Route::post('board/all-available', [OwnerBoardController::class, 'allAvailable'])->name('board.all-available');
    });
});
