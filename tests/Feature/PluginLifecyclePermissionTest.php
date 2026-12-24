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
use Illuminate\Support\Facades\Http;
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
    $manifest = fn (string $id) => json_encode(['id' => $id, 'name' => $id, 'description' => '', 'version' => '1.0.0', 'framework' => 'vue', 'modules' => ['./Home' => 'assets/Home.js', './my-page' => 'assets/my-page.js'], 'styles' => ['assets/style.css'], 'needs' => ['vue' => '3.5.48', 'react/jsx-runtime' => '19.3.0', '@creopse/bridge/vue' => '0.4.0'], 'author' => 'Someone', 'secret_note' => 'x']);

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
            ->assertJsonPath('data.0.framework', 'vue')->assertJsonPath('data.0.styles', ['assets/style.css'])
            // The panel finds a file by the exact name of its module or library
            ->assertJson(fn ($json) => $json->where('data.0.modules', ['./Home' => 'assets/Home.js', './my-page' => 'assets/my-page.js'])
                ->where('data.0.needs', ['vue' => '3.5.48', 'react/jsx-runtime' => '19.3.0', '@creopse/bridge/vue' => '0.4.0'])->etc())
            ->assertJsonMissingPath('data.0.secretNote');
    } finally {
        foreach (['shown', 'stopped'] as $id) {
            File::deleteDirectory(storage_path("plugins/$id"));
            File::deleteDirectory(public_path("creopse/plugins/$id"));
        }
        File::delete(storage_path('plugins/.active.json'));
    }
});

it('reads an active plugin under development from its server, and never waits for a stopped one', function () {
    $write = function (string $id) {
        File::ensureDirectoryExists(storage_path("plugins/$id"));
        File::put(storage_path("plugins/$id/plugin.json"), json_encode([
            'id' => $id, 'name' => 'Name of the backend', 'description' => '', 'version' => '1.0.0',
            'frontend_dev_url' => "http://$id.test:2161/", 'mode' => 'production', 'modules' => ['./Home' => 'assets/old.js'],
        ]));
    };
    $write('served');
    $write('silent');
    $write('stopped');
    File::put(storage_path('plugins/.active.json'), json_encode(['served' => true, 'silent' => true]));

    Http::fake([
        'served.test:2161/@creopse/manifest.json' => Http::response([
            'id' => 'served', 'name' => 'Name of the front', 'mode' => 'development', 'framework' => 'vue',
            'modules' => ['./Home' => '@creopse/Home.js'], 'development' => ['port' => 2161],
        ]),
        'silent.test:2161/*' => Http::failedConnection(),
    ]);

    try {
        $manager = User::factory()->create();
        $manager->givePermissionTo(PermissionList::MANAGE_PLUGINS->value);
        Sanctum::actingAs($manager, ['*']);

        $plugins = collect($this->getJson('/api/plugins')->assertOk()->json('data'))->keyBy('id');

        expect($plugins['served'])->toMatchArray([
            'name' => 'Name of the backend', 'mode' => 'development', 'hasFrontend' => true, 'modules' => ['./Home' => '@creopse/Home.js'],
        ])->and($plugins['silent'])->toMatchArray(['mode' => 'production', 'hasFrontend' => false, 'modules' => ['./Home' => 'assets/old.js']]);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'stopped.test'));
    } finally {
        foreach (['served', 'silent', 'stopped'] as $id) {
            File::deleteDirectory(storage_path("plugins/$id"));
        }
        File::delete(storage_path('plugins/.active.json'));
    }
});
