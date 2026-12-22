<?php

// Every first visit from a local address (development, tests, a server behind
// a proxy) used to wait for five outside services that could not answer.

use Creopse\Creopse\Helpers\IpLocation\Core\Aggregator;
use Creopse\Creopse\Http\Middleware\LogSessionHistory;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Http\Request;

it('does not look for local and private addresses', function (string $ip) {
    $start = microtime(true);

    expect((new Aggregator($ip))->fetchIpLocation())->toBe('Unable to find IP Geolocation')
        ->and(microtime(true) - $start)->toBeLessThan(0.1);
})->with(['127.0.0.1', '10.0.0.4', '172.16.3.2', '192.168.1.12', '::1', 'fd00::1', 'unknown']);

it('still records the visit, once', function () {
    $visit = fn () => (new LogSessionHistory)->handle(Request::create('/'), fn () => response('ok'));

    $visit();
    $visit();

    expect(UserSession::count())->toBe(1)
        ->and(UserSession::first()->location_data)->toBeNull();
});
