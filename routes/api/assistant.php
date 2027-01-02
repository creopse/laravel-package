<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\AssistantController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Assistant Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->prefix('/assistant')->name('assistant.')->group(function () {
    Route::middleware('permission:'.PermissionList::MANAGE_APP_SETTINGS->value)->group(function () {
        Route::get('/settings', [AssistantController::class, 'settings'])->name('settings');
        Route::put('/settings', [AssistantController::class, 'updateSettings'])->middleware('throttle:10,1,assistant-settings')->name('settings.update');
    });

    Route::get('/alt-estimate', [AssistantController::class, 'altEstimate'])
        ->middleware('permission:'.PermissionList::USE_ASSISTANT->value)->name('alt-estimate');

    // Paid by the site: for those who have its permission, and that of what the text is for
    Route::middleware(['permission:'.PermissionList::USE_ASSISTANT->value, 'throttle:60,1,assistant'])->group(function () {
        Route::post('/media-files/{mediaFile}/alt', [AssistantController::class, 'alt'])
            ->middleware('permission:'.PermissionList::UPLOAD_MEDIA->value)->whereNumber('mediaFile')->name('alt');
        Route::post('/pages/{page}/seo', [AssistantController::class, 'seo'])
            ->middleware('permission:'.PermissionList::MANAGE_CONTENT->value)->name('seo');
        // It reads nothing of the site: only the text that is sent
        Route::post('/write', [AssistantController::class, 'write'])->name('write');
    });
});
