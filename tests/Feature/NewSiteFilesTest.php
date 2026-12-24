<?php

use Composer\Semver\Semver;

/** The installer ends with a composer update: an older version there takes Creopse back */
it('asks for the released version of Creopse in a new site', function () {
    preg_match('/^## (\d+\.\d+\.\d+)/m', file_get_contents(__DIR__.'/../../CHANGELOG.md'), $latest);
    $site = json_decode(file_get_contents(__DIR__.'/../../publishables/files/composer.json'), true);

    expect(Semver::satisfies($latest[1], $site['require']['creopse/creopse']))->toBeTrue();
});
