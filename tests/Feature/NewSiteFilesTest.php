<?php

use Composer\Semver\Semver;
use Creopse\Creopse\CreopseServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The installer ends with a composer update: an older version there takes Creopse back */
it('asks for the released version of Creopse in a new site', function () {
    preg_match('/^## (\d+\.\d+\.\d+)/m', file_get_contents(__DIR__.'/../../CHANGELOG.md'), $latest);
    $site = json_decode(file_get_contents(__DIR__.'/../../publishables/files/composer.json'), true);

    expect(Semver::satisfies($latest[1], $site['require']['creopse/creopse']))->toBeTrue();
});

it('gives a new site the composer.json of its Laravel, without writing in the package', function () {
    $files = array_flip(ServiceProvider::pathsToPublish(CreopseServiceProvider::class, 'creopse-project-files'));
    $file = $files[base_path('composer.json')];

    expect(json_decode(file_get_contents($file), true)['require']['laravel/framework'])->toBe('^'.explode('.', Application::VERSION)[0].'.0')
        ->and(realpath($file))->toStartWith(realpath(sys_get_temp_dir()))
        ->and(glob(__DIR__.'/../../publishables/files/*temp*'))->toBe([]);
});
