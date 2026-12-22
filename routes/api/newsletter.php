<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\Newsletter\CampaignController;
use Creopse\Creopse\Http\Controllers\Newsletter\EmailController;
use Creopse\Creopse\Http\Controllers\Newsletter\PhoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Newsletter Routes
|--------------------------------------------------------------------------
*/

// SEC: these used to only require auth:sanctum - any authenticated
// account, including a self-registered one with zero permissions, could
// list/read/write campaigns and the subscriber list. Newsletter lives on
// the admin's Content Management page, so it's gated by manage-content
// here, same as the rest of that page - not manage-news.
Route::middleware(['auth:sanctum', 'permission:'.PermissionList::MANAGE_CONTENT->value])->group(function () {
    Route::post('newsletter/campaigns/{campaign}/send', [CampaignController::class, 'send'])->name('campaigns.send');
    Route::post('newsletter/campaigns/{campaign}/stop', [CampaignController::class, 'stop'])->name('campaigns.stop');
    Route::post('newsletter/campaigns/{campaign}/test', [CampaignController::class, 'test'])
        ->middleware('throttle:5,1,newsletter-test')
        ->name('campaigns.test');
    Route::apiResource('newsletter/campaigns', CampaignController::class);

    Route::post('newsletter/emails/import', [EmailController::class, 'import'])->name('emails.import');
    Route::post('newsletter/phones/import', [PhoneController::class, 'import'])->name('phones.import');

    Route::apiResource('newsletter/emails', EmailController::class)->except(['store']);

    Route::apiResource('newsletter/phones', PhoneController::class)->except(['store']);
});

// The forms of the site
Route::middleware('throttle:20,1,newsletter')->group(function () {
    Route::apiResource('newsletter/emails', EmailController::class)->only(['store']);

    Route::apiResource('newsletter/phones', PhoneController::class)->only(['store']);
});
