<?php

use Creopse\Creopse\Helpers\InstallationState;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    File::ensureDirectoryExists(dirname(InstallationState::lockPath()));
    File::put(InstallationState::lockPath(), '');
    File::delete(InstallationState::completionMarkerPath());
});

afterEach(function () {
    File::delete([InstallationState::lockPath(), InstallationState::completionMarkerPath()]);
});

dataset('installer routes', [
    ['POST', '/api/install/create-admin'],
    ['POST', '/api/server/configure'],
    ['POST', '/api/database/test'],
    ['POST', '/api/database/create'],
    ['GET', '/api/database/migrate'],
    ['GET', '/api/database/seed'],
]);

it('refuses every installer route once an account exists, even with the lock file', function (string $method, string $uri) {
    User::factory()->create();

    $this->json($method, $uri)
        ->assertStatus(403)
        ->assertJsonPath('errorCode', 'installation/already_completed');
})->with('installer routes');

it('refuses every installer route once the installation was finalized, even with the lock file', function (string $method, string $uri) {
    File::put(InstallationState::completionMarkerPath(), '{}');

    $this->json($method, $uri)->assertStatus(403);
})->with('installer routes');

it('also counts soft deleted accounts', function () {
    User::factory()->create()->delete();

    $this->postJson('/api/database/create')->assertStatus(403);
});

it('still lets the wizard finalize after the administrator was created', function () {
    User::factory()->create();

    // Not a 403: the request got past the middleware.
    expect($this->postJson('/api/install/finalize')->status())->not->toBe(403);
});

it('reports the installation as required only while it is pending', function () {
    $this->getJson('/api')->assertOk()->assertJsonPath('data.installationRequired', true);

    User::factory()->create();

    $this->getJson('/api')->assertOk()->assertJsonPath('data.installationRequired', false);
});

it('does not ship the lock file with the published admin', function () {
    expect(File::exists(__DIR__.'/../../creopse/install.lock'))->toBeFalse();
});
