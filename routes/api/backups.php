<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\BackupController;
use Creopse\Creopse\Services\Backups\Backups;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Backups Routes
|--------------------------------------------------------------------------
*/

Route::prefix('/backups')->name('backups.')->group(function () {
    // Only through a link of a few minutes, given by the route below
    Route::get('/{name}/download', [BackupController::class, 'download'])
        ->where('name', Backups::NAME_PATTERN)
        ->middleware('signed:relative')
        ->name('download');

    Route::middleware(['auth:sanctum', 'permission:'.PermissionList::MANAGE_BACKUPS->value])->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('index');
        Route::post('/', [BackupController::class, 'store'])->name('store');
        Route::put('/settings', [BackupController::class, 'updateSettings'])->name('settings');
        Route::post('/{name}/link', [BackupController::class, 'link'])->where('name', Backups::NAME_PATTERN)->name('link');
        Route::delete('/{name}', [BackupController::class, 'destroy'])->where('name', Backups::NAME_PATTERN)->name('destroy');
    });
});
