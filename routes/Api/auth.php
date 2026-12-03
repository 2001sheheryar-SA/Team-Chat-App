<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\EmailLinkExpired;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\PasswordResetLinkExpired;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware([EnsureEmailIsVerified::class, 'throttle:10,1']);

    Route::post('/invitation/register/{token}', [AuthController::class, 'invitationregister'])
        ->middleware(EmailLinkExpired::class);

    Route::post('/invitation/login/{token}', [AuthController::class, 'invitationlogin'])
        ->middleware(EmailLinkExpired::class);

    Route::post('/forgetpassword/{token}', [AuthController::class, 'forgetpassword'])
        ->middleware(PasswordResetLinkExpired::class);

    Route::middleware('auth.token')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        //Route::get('/company', [AuthController::class, 'dashboard']);
        // Route::post('/auth/profile-pic', [AuthController::class, 'profilepic']);
    });
});