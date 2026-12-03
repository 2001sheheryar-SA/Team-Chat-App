<?php

use App\Http\Controllers\CompanyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth.token')->group(function () {

    Route::get('/company', [CompanyController::class, 'dashboard']);

    Route::get('/company/{company}/members', [CompanyController::class, 'showmembers']);
});