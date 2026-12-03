<?php

use App\Http\Controllers\Api\V1\StatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('auth.token')->group(function () {
        // Status routes with {user} ID
        Route::put('/users/{user}/status', [StatusController::class, 'update']);
        Route::delete('/users/{user}/status/custom', [StatusController::class, 'destroyCustom']);
    });
});

