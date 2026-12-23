<?php

use Creopse\Creopse\Http\Controllers\InstallController;
use Creopse\Creopse\Http\Controllers\Settings\MailSettingController;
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

        // Before the account is created: the installer closes after it
        Route::post('/mail', [MailSettingController::class, 'install'])->middleware('installation.pending')->name('mail');
        Route::post('/mail/test', [MailSettingController::class, 'test'])->middleware(['installation.pending', 'throttle:10,1,mail-test'])->name('mail.test');
    });
