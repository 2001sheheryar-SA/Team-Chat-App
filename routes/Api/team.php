<?php

use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamMemberController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\ChannelMessageController;

Route::prefix('v1')->group(function () {

    Route::middleware('auth.token')->group(function () {
        Route::get('{company}/teams', [TeamController::class, 'index']);
        Route::post('{company}/teams', [TeamController::class, 'store']);
        Route::get('{company}/teams/{team}', [TeamController::class, 'show']);
        Route::put('{company}/teams/{team}', [TeamController::class, 'update']);
        Route::delete('{company}/teams/{team}', [TeamController::class, 'destroy']);

        Route::get('{company}/teams/{team}/members', [TeamMemberController::class, 'index']);

        Route::post('{company}/teams/{team}/member', [TeamMemberController::class, 'store']);
        Route::delete('{company}/teams/{team}/members/{targetuser}', [TeamMemberController::class, 'destroy']);

        Route::get('{company}/teams/{team}/notmembers', [TeamMemberController::class, 'notmembers']);

        Route::post('{company}/teams/{team}/multiplemembers', [TeamMemberController::class, 'multiplemembers']);
      
    });
});
