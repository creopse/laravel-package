<?php

use Creopse\Creopse\Http\Controllers\Newsletter\UnsubscribeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Newsletter unsubscribe link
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
