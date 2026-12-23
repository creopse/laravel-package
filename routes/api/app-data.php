<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\AppInformationController;
use Creopse\Creopse\Http\Controllers\Settings\AppSettingController;
use Creopse\Creopse\Http\Controllers\Settings\MailSettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Data Routes
|--------------------------------------------------------------------------
*/

// Public reads: needed to render branding (logo, colors, auth page
// background) before a session can exist - the login page itself depends
// on them. app-information has nothing sensitive in it at all, so its
// whole index is public; app-settings also holds real secrets (translation
// API keys), so only an explicit, hand-picked allowlist of keys is exposed
// here - see AppSettingController::publicIndex(). Everything else in both
// resources, including writes, stays behind auth:sanctum below.
Route::prefix('/app-settings')->group(function () {
    Route::get('/public', [AppSettingController::class, 'publicIndex'])->name('app-settings.public');
});

Route::prefix('/app-information')->group(function () {
    Route::get('/', [AppInformationController::class, 'index'])->name('app-information.index');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('/mail-settings')
        ->middleware('permission:'.PermissionList::MANAGE_APP_SETTINGS->value)
        ->group(function () {
            Route::get('/', [MailSettingController::class, 'show'])->name('mail-settings.show');
            Route::put('/', [MailSettingController::class, 'update'])->middleware('throttle:10,1,mail-settings')->name('mail-settings.update');
            Route::post('/test', [MailSettingController::class, 'test'])->middleware('throttle:10,1,mail-test')->name('mail-settings.test');
        });

    Route::prefix('/app-settings')->group(function () {
        // App Settings
        Route::get('/', [AppSettingController::class, 'index'])->name('app-settings.index');

        Route::put('/', [AppSettingController::class, 'update'])
            ->middleware('permission:'.PermissionList::MANAGE_APP_SETTINGS->value)
            ->name('app-settings.update');
    });

    Route::prefix('/app-information')->group(function () {
        // App Information
        // Edited from the admin's Content screen, not from App Settings.
        Route::put('/', [AppInformationController::class, 'update'])
            ->middleware('permission:'.PermissionList::MANAGE_CONTENT->value)
            ->name('app-information.update');
    });
});
