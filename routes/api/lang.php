<?php

use Creopse\Creopse\Http\Controllers\Settings\AppSettingController;
use Creopse\Creopse\Http\Controllers\TranslationController;
use Illuminate\Support\Facades\Route;
use TomLerendu\LaravelConvertCaseMiddleware\ConvertResponseToCamelCase;

/*
|--------------------------------------------------------------------------
| API Lang Routes
|--------------------------------------------------------------------------
*/

// The keys are texts or names written in the files of the site: they stay as they are
Route::get('/translations/{locale}', [TranslationController::class, 'getTranslations'])
    ->withoutMiddleware(ConvertResponseToCamelCase::class);

// Paid by the site: only for those who write its texts
Route::post('/translate', [TranslationController::class, 'translate'])
    ->middleware(['auth:sanctum', 'permission:'.implode('|', AppSettingController::TRANSLATION_PERMISSIONS), 'throttle:60,1,translate'])
    ->name('translate');
