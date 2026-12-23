<?php

use Creopse\Creopse\Http\Controllers\Settings\AppSettingController;
use Creopse\Creopse\Http\Controllers\TranslationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Lang Routes
|--------------------------------------------------------------------------
*/

Route::get('/translations/{locale}', [TranslationController::class, 'getTranslations']);

// Paid by the site: only for those who write its texts
Route::post('/translate', [TranslationController::class, 'translate'])
    ->middleware(['auth:sanctum', 'permission:'.implode('|', AppSettingController::TRANSLATION_PERMISSIONS), 'throttle:60,1,translate'])
    ->name('translate');
