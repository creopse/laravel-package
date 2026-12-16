<?php

// Credentials are allowed below, so never fall back to a wildcard: without
// SANCTUM_STATEFUL_DOMAINS, only the site and its admin panel are trusted.
$stateful = env('SANCTUM_STATEFUL_DOMAINS')
    ? explode(',', env('SANCTUM_STATEFUL_DOMAINS'))
    : array_map(function ($url) {
        $port = parse_url($url, PHP_URL_PORT);

        return parse_url($url, PHP_URL_HOST).($port ? ":{$port}" : '');
    }, array_filter([env('APP_URL', 'http://localhost'), env('ADMIN_URL')]));

$stateful = array_values(array_unique(array_filter(array_map('trim', $stateful))));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'api', 'storage/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => config('app.env') === 'production'
        ? array_map(fn ($d) => 'https://'.$d, $stateful)
        : array_merge(
            array_map(fn ($d) => 'http://'.$d, $stateful),
            array_map(fn ($d) => 'https://'.$d, $stateful)
        ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
