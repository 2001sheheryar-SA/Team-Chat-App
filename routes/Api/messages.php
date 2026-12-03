<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\ChannelMessageController;

Route::prefix('v1')->group(function () {

    Route::middleware('auth.token')->group(function () {
       
        Route::get('{company}/teams/{team}/channels/{channel}/messages', [ChannelMessageController::class, 'index']);
        Route::post('{company}/teams/{team}/channels/{channel}/messages', [ChannelMessageController::class, 'store']);
        Route::patch('{company}/teams/{team}/channels/{channel}/messages/{message}', [ChannelMessageController::class, 'update']);
        Route::delete('{company}/teams/{team}/channels/{channel}/messages/{message}', [ChannelMessageController::class, 'destroy']);


        Route::get('{company}/teams/{team}/channels/{channel}/messages/{message}/replies', [ChannelMessageController::class, 'replies']);
        Route::post('{company}/teams/{team}/channels/{channel}/messages/{message}/replies', [ChannelMessageController::class, 'storeReply']);
        Route::post('{company}/teams/{team}/channels/{channel}/messages/{message}/forward', [ChannelMessageController::class, 'forward']);

        Route::put('{company}/teams/{team}/channels/{channel}/messages/{message}/reactions', [ChannelMessageController::class, 'react']);
        Route::delete('{company}/teams/{team}/channels/{channel}/messages/{message}/reactions/{emoji}', [ChannelMessageController::class, 'removeReaction']);

        Route::post('{company}/teams/{team}/channels/{channel}/messages/{message}/pin', [ChannelMessageController::class, 'pin']);
        Route::delete('{company}/teams/{team}/channels/{channel}/messages/{message}/pin', [ChannelMessageController::class, 'unpin']);

        Route::post('{company}/teams/{team}/channels/{channel}/messages/{message}/save', [ChannelMessageController::class, 'save']);
        Route::delete('{company}/teams/{team}/channels/{channel}/messages/{message}/save', [ChannelMessageController::class, 'unsave']);

        Route::get('{company}/teams/{team}/channels/{channel}/unread-count', [ChannelMessageController::class, 'unreadCount']);
        Route::post('{company}/teams/{team}/channels/{channel}/read', [ChannelMessageController::class, 'updateReadPosition']);
        
        Route::get('{company}/teams/{team}/channels/{channel}/messages/{message}/attachments/{attachment}', [ChannelMessageController::class, 'attachment']);
        Route::post('{company}/teams/{team}/channels/{channel}/messages/link-preview', [ChannelMessageController::class, 'linkPreview']);


        Route::get('{company}/teams/{team}/channels/{channel}/messages/{message}/pinned-messages', [ChannelMessageController::class, 'pinmessages']);
        Route::get('{company}/teams/{team}/channels/{channel}/messages/{message}', [ChannelMessageController::class, 'show']);

        Route::post('{company}/teams/{team}/channels/{channel}/messages/{message}/reactions', [ChannelMessageController::class, 'toggle']);

        Route::get('files/recent', [ChannelMessageController::class, 'recent']);
    });
});
