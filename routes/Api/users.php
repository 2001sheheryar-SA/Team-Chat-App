<?php

use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('auth.token')->group(function () {
        // Read-only public user profile (e.g. /api/v1/users/{user})
        Route::get('/users/{user}', [UserController::class, 'show']);
    });
});

