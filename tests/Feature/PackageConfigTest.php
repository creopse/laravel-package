<?php

use Creopse\Creopse\CreopseServiceProvider;

function applyPackageConfig(): void
{
    $provider = new CreopseServiceProvider(app());

    (fn () => $this->applyPackageConfig())->call($provider);
}

function corsConfigWith(array $env): array
{
    $keys = ['SANCTUM_STATEFUL_DOMAINS', 'APP_URL', 'ADMIN_URL'];
    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
        unset($_ENV[$key], $_SERVER[$key]);

        if (isset($env[$key])) {
            $_ENV[$key] = $_SERVER[$key] = $env[$key];
        }
    }

    try {
        return require __DIR__.'/../../config/cors.php';
    } finally {
        foreach ($previous as $key => [$envValue, $serverValue]) {
            unset($_ENV[$key], $_SERVER[$key]);

            if ($envValue !== null) {
                $_ENV[$key] = $envValue;
            }
            if ($serverValue !== null) {
                $_SERVER[$key] = $serverValue;
            }
        }
    }
}

it('applies the package values when the configuration is not cached', function () {
    config(['frontend.progress_color' => '#123456']);

    applyPackageConfig();

    expect(config('frontend.progress_color'))->toBe('#29d');
});

it('keeps the cached values when the configuration is cached', function () {
    app()->instance('config_loaded_from_cache', true);
    // Laravel 11 looks for the cache file instead
    $_ENV['APP_CONFIG_CACHE'] = __FILE__;

    config([
        'frontend.progress_color' => '#123456',
        'cors.allowed_origins' => ['https://example.com'],
    ]);

    try {
        applyPackageConfig();
    } finally {
        unset($_ENV['APP_CONFIG_CACHE']);
    }

    expect(config('frontend.progress_color'))->toBe('#123456')
        ->and(config('cors.allowed_origins'))->toBe(['https://example.com']);
});

it('trusts only the site and its admin panel when no stateful domain is set', function () {
    config(['app.env' => 'production']);

    expect(corsConfigWith([
        'APP_URL' => 'https://example.com',
        'ADMIN_URL' => 'https://admin.example.com:4320',
    ])['allowed_origins'])->toBe(['https://example.com', 'https://admin.example.com:4320']);
});

it('never falls back to a wildcard origin', function () {
    expect(implode(' ', corsConfigWith([])['allowed_origins']))->not->toContain('*');
});

it('uses the stateful domains when they are set', function () {
    config(['app.env' => 'production']);

    expect(corsConfigWith([
        'APP_URL' => 'https://example.com',
        'SANCTUM_STATEFUL_DOMAINS' => 'a.com, b.com',
    ])['allowed_origins'])->toBe(['https://a.com', 'https://b.com']);
});
