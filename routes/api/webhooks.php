<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\Settings\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Webhooks Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'permission:'.PermissionList::MANAGE_APP_SETTINGS->value])
    ->controller(WebhookController::class)
    ->group(function () {
        Route::apiResource('webhooks', WebhookController::class)->except('show');
        Route::get('webhooks/{webhook}/secret', 'secret')->name('webhooks.secret');
        Route::post('webhooks/{webhook}/secret', 'renewSecret')->name('webhooks.renew-secret');
        Route::get('webhooks/{webhook}/deliveries', 'deliveries')->name('webhooks.deliveries');
        Route::get('webhook-deliveries/{delivery}', 'delivery')->name('webhook-deliveries.show');

        // Each of them calls another server
        Route::middleware('throttle:20,1,webhooks')->group(function () {
            Route::post('webhooks/{webhook}/test', 'test')->name('webhooks.test');
            Route::post('webhook-deliveries/{delivery}/resend', 'resend')->name('webhook-deliveries.resend');
        });
    });
