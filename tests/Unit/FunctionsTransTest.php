<?php

use Creopse\Creopse\Helpers\Functions;
use Illuminate\Support\Facades\Log;

it('returns the current locale, or the first filled one', function () {
    app()->setLocale('fr');

    expect(Functions::trans('{"en":"Hello","fr":"Bonjour"}'))->toBe('Bonjour')
        ->and(Functions::trans('{"en":"Hello","fr":""}'))->toBe('Hello');
});

it('returns an empty string without logging when there is nothing to translate', function (?string $value) {
    Log::spy();

    expect(Functions::trans($value))->toBe('');

    Log::shouldNotHaveReceived('channel');
    Log::shouldNotHaveReceived('debug');
})->with([null, '', 'plain text', '123', '{}']);
