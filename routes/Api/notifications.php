<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ScheduledMessageController;
use App\Http\Controllers\Api\V1\ReminderController;

Route::prefix('v1')->group(function () {
    Route::middleware('auth.token')->group(function () {
        // Notifications Routes
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unread']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

        // Scheduled Messages Routes
        Route::post('/scheduled-messages', [ScheduledMessageController::class, 'store']);
        Route::get('/scheduled-messages', [ScheduledMessageController::class, 'index']);

        // Reminders Routes
        Route::post('/reminders', [ReminderController::class, 'store']);
        Route::get('/reminders', [ReminderController::class, 'index']);
        Route::delete('/reminders/{id}', [ReminderController::class, 'destroy']);
    });
});