<?php

declare(strict_types=1);

use App\Http\Controllers\Poll\PollController;
use Illuminate\Support\Facades\Route;

/*
| PollApi routes  (include from routes/api.php:  require __DIR__.'/PollApi.php';)
| Prefix: /api/polls
*/
Route::middleware('auth.token')
    ->prefix('v1')
    ->controller(PollController::class)
    ->group(function () {
        Route::get('polls', 'index');
        // Route::get('polls/{poll}', 'show');
        // Route::post('polls/{poll}/cancel', 'cancel');

        Route::post('{channel}/polls', 'store');   

        Route::put('polls/{poll}/close', 'close');
        Route::get('poll/get-result', 'get_result');
        Route::get('poll/get-question', 'get_questions');
        Route::post('poll/answer', 'storeAnswer');
        
    });



// Route::middleware('auth.token')
//     ->prefix('v1')
//     ->controller(PollResponseController::class)
//     ->group(function () {
        
//         Route::post('/{id}/responses', 'store');         // submit answers
//         Route::get('/{id}/results', 'results');          // results (respects visibility)
//         Route::get('/{id}/my-response', 'myResponse');   // has current user voted?
//     });
