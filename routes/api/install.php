<?php

use Creopse\Creopse\Http\Controllers\InstallController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Install Routes
|--------------------------------------------------------------------------
*/

Route::name('install.')
    ->prefix('/install')
    ->withoutMiddleware(config('installer.excluded_middleware'))
    ->group(function () {
        Route::post('/finalize', [InstallController::class, 'finalize'])->middleware('installation.pending:finalize')->name('finalize');
        Route::post('/create-admin', [InstallController::class, 'createAdmin'])->middleware('installation.pending')->name('create-admin');
    });
