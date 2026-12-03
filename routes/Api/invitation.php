<?php

use App\Http\Controllers\InvitationController;
use App\Http\Middleware\EmailLinkExpired;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('/auth/verify/{token}', [InvitationController::class, 'accountverify'])
        ->middleware(EmailLinkExpired::class)
        ->name('verify-account');

    Route::post('/forgetpassword', [InvitationController::class, 'forgetpassword'])
        ->middleware('throttle:5,1');

    Route::middleware('auth.token')->group(function () {
        Route::post('/sendinvitation', [InvitationController::class, 'sendinvitation'])
            ->name('sendinvitation');
    });
});