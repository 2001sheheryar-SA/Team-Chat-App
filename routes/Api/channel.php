<?php

use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ChannelMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth.token')->group(function (): void {
    Route::get('{company}/teams/{team}/channels', [ChannelController::class, 'index']);
    Route::post('{company}/teams/{team}/channels', [ChannelController::class, 'store']);
    Route::get('{company}/teams/{team}/channels/{channel}', [ChannelController::class, 'show']);
    Route::patch('{company}/teams/{team}/channels/{channel}', [ChannelController::class, 'update']);
    Route::delete('{company}/teams/{team}/channels/{channel}', [ChannelController::class, 'destroy']);

    Route::get('{company}/teams/{team}/channels/{channel}/members', [ChannelMemberController::class, 'index']);
    Route::get('{company}/teams/{team}/channels/{channel}/available-members', [ChannelMemberController::class, 'availableMembers']);
    Route::post('{company}/teams/{team}/channels/{channel}/members', [ChannelMemberController::class, 'store']);
    Route::post('{company}/teams/{team}/channels/{channel}/join', [ChannelMemberController::class, 'join']);
    Route::delete('{company}/teams/{team}/channels/{channel}/members/{targetUser}', [ChannelMemberController::class, 'destroy']);
    Route::delete('{company}/teams/{team}/channels/{channel}/leave', [ChannelMemberController::class, 'leave']);
});
