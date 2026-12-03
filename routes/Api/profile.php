<?php

use App\Http\Controllers\Api\V1\AvatarController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    

        // Public: <img> tags cannot send a token
    Route::get('/avatars/{path}', [AvatarController::class, 'show'])
        ->where('path', '.*')
        ->name('avatars.show');
        
    Route::middleware('auth.token')->group(function () {
        // Authenticated user profile routes with {user} ID
        Route::get('/users/{user}/profile', [MeController::class, 'show']);
        Route::patch('/users/{user}/profile', [MeController::class, 'update']);

        // Avatar routes with {user} ID
        Route::post('/users/{user}/avatar', [AvatarController::class, 'store']);
        Route::delete('/users/{user}/avatar', [AvatarController::class, 'destroy']);

        // Password route with {user} ID
        Route::put('/users/{user}/password', [PasswordController::class, 'update']);

        // Settings routes with {user} ID
        //Route::get('/users/{user}/settings', [SettingsController::class, 'show']);
        //Route::patch('/users/{user}/settings', [SettingsController::class, 'update']);

        // User Preferences route with {user} ID
        Route::patch('/users/{user}/preferences', [SettingsController::class, 'updatePreferences']);

        // Email Visibility route with {user} ID
        Route::patch('/users/{user}/email-visibility', [SettingsController::class, 'updateEmailVisibility']);

    });
});

