<?php

use App\Http\Controllers\ChannelController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth.token')->group(function (): void {
    Route::get('{company}/direct-channels', [ChannelController::class, 'directIndex']);
    Route::post('{company}/direct-channels', [ChannelController::class, 'direct']);
    Route::patch('{company}/direct-channels/{channel}/recent', [ChannelController::class, 'updateDirectRecent']);
    Route::get('{company}/direct-channels/{channel}', [ChannelController::class, 'showDirect']);
});