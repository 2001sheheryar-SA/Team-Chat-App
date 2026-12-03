<?php

use App\Http\Controllers\VoiceNoteController;
use Illuminate\Support\Facades\Route;


Route::prefix('v1')->group(function () {
    Route::get('/voice-notes/{voiceNote}/file', [VoiceNoteController::class, 'file'])
        ->middleware(['signed:relative', 'throttle:120,1'])
        ->name('voice-notes.file');

    Route::middleware('auth.token')->group(function () {
        Route::post('/voice-notes', [VoiceNoteController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('voice-notes.store');

        Route::get('/voice-notes/{voiceNote}', [VoiceNoteController::class, 'show'])
            ->name('voice-notes.show');

        Route::delete('/voice-notes/{voiceNote}', [VoiceNoteController::class, 'destroy'])
            ->name('voice-notes.destroy');
    });
});