<?php

use Creopse\Creopse\Http\Controllers\Newsletter\ConfirmController;
use Creopse\Creopse\Http\Controllers\Newsletter\UnsubscribeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Newsletter links
|--------------------------------------------------------------------------
|
| Outside of the web group: the mail services call it without a session nor
| a CSRF token. The signature of the link stands for both.
*/

Route::middleware('signed:relative')->group(function () {
    Route::get('/newsletter/unsubscribe/{id}', [UnsubscribeController::class, 'show'])
        ->whereNumber('id')
        ->name('newsletter.unsubscribe');

    Route::post('/newsletter/unsubscribe/{id}', [UnsubscribeController::class, 'store'])
        ->whereNumber('id');
});

// The controller checks the signature: a link that is too old gets a page that
// says so
Route::get('/newsletter/confirm/{id}/{hash}', [ConfirmController::class, 'show'])
    ->whereNumber('id')
    ->name('newsletter.confirm');

Route::post('/newsletter/confirm/{id}/{hash}', [ConfirmController::class, 'store'])
    ->whereNumber('id');
