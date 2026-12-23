<?php

// SEC-09: install() extracts an uploaded ZIP straight into storage/plugins
// (backend PHP) and public/creopse/plugins (frontend), then runs its
// migrations and loads it - any authenticated caller could get arbitrary
// code execution, and index/show were reachable with no auth at all. All 7
// routes now require the manage-plugins permission, matching what the admin
// frontend already gates the whole Plugins page behind.

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

it('refuses every plugin route to a guest', function (string $method, string $url) {
    $this->json($method, $url)->assertStatus(401);
})->with([
    'index' => ['GET', '/api/plugins'],
    'show' => ['GET', '/api/plugins/some-plugin'],
    'install' => ['POST', '/api/plugins/install'],
    'update' => ['PUT', '/api/plugins/some-plugin/update'],
    'enable' => ['PUT', '/api/plugins/some-plugin/enable'],
    'disable' => ['PUT', '/api/plugins/some-plugin/disable'],
    'uninstall' => ['DELETE', '/api/plugins/some-plugin/uninstall'],
]);

it('refuses every plugin route to an authenticated caller without manage-plugins', function (string $method, string $url) {
    Sanctum::actingAs(User::factory()->create(), ['*']);

    $this->json($method, $url)->assertStatus(403);
})->with([
    'index' => ['GET', '/api/plugins'],
    'show' => ['GET', '/api/plugins/some-plugin'],
    'install' => ['POST', '/api/plugins/install'],
    'update' => ['PUT', '/api/plugins/some-plugin/update'],
    'enable' => ['PUT', '/api/plugins/some-plugin/enable'],
    'disable' => ['PUT', '/api/plugins/some-plugin/disable'],
    'uninstall' => ['DELETE', '/api/plugins/some-plugin/uninstall'],
]);

it('lets a caller with manage-plugins through the permission gate', function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionList::MANAGE_PLUGINS->value);
    Sanctum::actingAs($manager, ['*']);

    $this->getJson('/api/plugins')->assertOk();
    $this->getJson('/api/plugins/does-not-exist')->assertStatus(404);
    $this->putJson('/api/plugins/does-not-exist/enable')->assertStatus(404);
    $this->putJson('/api/plugins/does-not-exist/disable')->assertStatus(409);
    $this->deleteJson('/api/plugins/does-not-exist/uninstall')->assertStatus(404);
    // No file attached: validation runs (past the permission gate) and fails.
    $this->postJson('/api/plugins/install')->assertStatus(422);
    $this->putJson('/api/plugins/does-not-exist/update')->assertStatus(422);
});

it('gives the active plugins to those who manage the content, without the rest', function () {
    $manifest = fn (string $id) => json_encode(['id' => $id, 'name' => $id, 'description' => '', 'version' => '1.0.0', 'entry' => 'remoteEntry.js', 'author' => 'Someone', 'secret_note' => 'x']);

    foreach (['shown', 'stopped'] as $id) {
        File::ensureDirectoryExists(storage_path("plugins/$id"));
        File::ensureDirectoryExists(public_path("creopse/plugins/$id"));
        File::put(storage_path("plugins/$id/plugin.json"), $manifest($id));
    }

    File::put(storage_path('plugins/.active.json'), json_encode(['shown' => true, 'stopped' => false]));

    try {
        $this->getJson('/api/plugins/active')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->getJson('/api/plugins/active')->assertOk()->assertJsonCount(0, 'data');

        $editor = User::factory()->create();
        $editor->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
        Sanctum::actingAs($editor, ['*']);
        $this->getJson('/api/plugins/active')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'shown')->assertJsonPath('data.0.hasFrontend', true)
            ->assertJsonMissingPath('data.0.secretNote');
    } finally {
        foreach (['shown', 'stopped'] as $id) {
            File::deleteDirectory(storage_path("plugins/$id"));
            File::deleteDirectory(public_path("creopse/plugins/$id"));
        }
        File::delete(storage_path('plugins/.active.json'));
    }
});
