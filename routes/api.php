<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OrganizerRequestController;

Route::prefix('v1')->name('api.v1.')->group(function () {

    // Public routes
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('register');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login');

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout'])
            ->name('logout');

        Route::get('/me', [AuthController::class, 'me'])
            ->name('me');

        Route::post('/organizer-requests', [
            OrganizerRequestController::class,
            'store',
        ])->name('organizer-requests.store');

        Route::get('/organizer-requests', [
            OrganizerRequestController::class,
            'index',
        ])->name('organizer-requests.index');

        Route::get('/organizer-requests/{organizerRequest}', [
            OrganizerRequestController::class,
            'show',
        ])->name('organizer-requests.show');

        Route::patch('/organizer-requests/{organizerRequest}/approve', [
            OrganizerRequestController::class,
            'approve',
        ])->name('organizer-requests.approve');

        Route::patch('/organizer-requests/{organizerRequest}/reject', [
            OrganizerRequestController::class,
            'reject',
        ])->name('organizer-requests.reject');

        Route::delete('/organizer-requests/{organizerRequest}', [
            OrganizerRequestController::class,
            'destroy',
        ])->name('organizer-requests.destroy');
    });
});
