<?php

use Creopse\Creopse\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Search Routes
|--------------------------------------------------------------------------
*/

// The service looks only in what the user can read
Route::middleware('auth:sanctum')->get('/search', SearchController::class)->name('search');
