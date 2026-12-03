<?php

use App\Http\Controllers\Api\V1\ChannelMessageController;
use App\Http\Controllers\Api\V1\DirectChannelMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth.token')->group(function (): void {
    Route::get('{company}/direct-channels/{channel}/messages', [DirectChannelMessageController::class, 'index']);
    Route::post('{company}/direct-channels/{channel}/messages', [DirectChannelMessageController::class, 'store']);
    Route::patch('{company}/direct-channels/{channel}/messages/{message}', [DirectChannelMessageController::class, 'update']);
    Route::delete('{company}/direct-channels/{channel}/messages/{message}', [DirectChannelMessageController::class, 'destroy']);



    Route::post('{company}/direct-channels/{channel}/messages/{message}/replies', [ChannelMessageController::class, 'storeReply']);

    Route::get('{company}/direct-channels/{channel}/messages/{message}/replies', [ChannelMessageController::class, 'replies']);

    Route::post('{company}/direct-channels/{channel}/messages/{message}/pin', [ChannelMessageController::class, 'pin']);

    Route::delete('{company}/direct-channels/{channel}/messages/{message}/pin', [ChannelMessageController::class, 'unpin']);

    Route::get('{company}/direct-channels/{channel}/messages/{message}/pinned-messages', [ChannelMessageController::class, 'pinmessages']);

    Route::get('{company}/direct-channels/{channel}/messages/{message}', [ChannelMessageController::class, 'show']);

    Route::post('{company}/direct-channels/{channel}/messages/{message}/reactions', [ChannelMessageController::class, 'toggle']);

    Route::get('{company}/direct-channels/{channel}/messages/{message}/attachments/{attachment}', [ChannelMessageController::class, 'attachment']);
});
