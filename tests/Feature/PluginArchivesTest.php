<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/** An archive as the command line makes it. Each one has its own class: PHP keeps those it has read. */
function pluginArchive(string $id, string $class, string $table, ?string $boot = null): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'plugin');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('plugin.json', json_encode([
        'id' => $id, 'name' => $id, 'version' => '1.0.0', 'plugin' => "$class\\Main", 'autoload' => ['psr-4' => ["$class\\" => 'src/']],
    ]));
    $zip->addFromString('frontend/assets/Home.js', '//');
    $zip->addFromString('backend/src/Main.php', "<?php namespace $class;
        class Main implements \\Creopse\\Creopse\\Contracts\\PluginInterface {
            public function getId(): string { return '$id'; }
            public function getVersion(): string { return '1.0.0'; }
            public function getDependencies(): array { return []; }
            public function boot(\\Creopse\\Creopse\\PluginManager \$manager): void { $boot }
        }");
    $zip->addFromString("backend/database/migrations/2020_01_01_000000_create_$table.php", "<?php
        return new class extends \\Illuminate\\Database\\Migrations\\Migration {
            public function up(): void { \\Illuminate\\Support\\Facades\\Schema::create('$table', fn (\$table) => \$table->id()); }
            public function down(): void { \\Illuminate\\Support\\Facades\\Schema::dropIfExists('$table'); }
        };");
    $zip->close();

    return UploadedFile::fake()->createWithContent('plugin.zip', file_get_contents($path));
}

function notAPlugin(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'plugin');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('readme.txt', 'Hello');
    $zip->close();

    return UploadedFile::fake()->createWithContent('plugin.zip', file_get_contents($path));
}

$clean = function () {
    foreach (glob(storage_path('plugins/acme-*')) ?: [] as $folder) {
        File::deleteDirectory($folder);
    }
    foreach (glob(public_path('creopse/plugins/acme-*')) ?: [] as $folder) {
        File::deleteDirectory($folder);
    }
    File::deleteDirectory(storage_path('tmp'));
    File::delete(storage_path('plugins/.active.json'));
};

beforeEach(function () use ($clean) {
    $clean();
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionList::MANAGE_PLUGINS->value);
    Sanctum::actingAs($manager, ['*']);
});
afterEach($clean);

it('loads an active plugin whose identifier has a slash', function () {
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/loaded', 'AcmeLoaded', 'acme_loaded')])->assertOk();

    $stopped = new PluginManager($this->app);
    $stopped->discoverAll();
    expect($stopped->hasPlugin('acme/loaded'))->toBeFalse();

    $this->putJson('/api/plugins/acme-loaded/enable')->assertOk();

    $manager = new PluginManager($this->app);
    $manager->discoverAll();
    expect($manager->hasPlugin('acme/loaded'))->toBeTrue();
});

it('keeps the site up when a plugin fails to start', function () {
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/broken', 'AcmeBroken', 'acme_broken', "throw new \\Exception('No');")])->assertOk();
    $this->putJson('/api/plugins/acme-broken/enable')->assertOk();

    $manager = new PluginManager($this->app);
    $manager->discoverAll();
    $manager->bootAll();

    expect($manager->hasPlugin('acme/broken'))->toBeTrue();
});

it('updates a plugin with a POST, but not with the archive of another one', function () {
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/one', 'AcmeOne', 'acme_one')])->assertOk();

    $this->post('/api/plugins/acme-one/update', ['plugin' => pluginArchive('acme/two', 'AcmeTwo', 'acme_two')])
        ->assertStatus(422)->assertJsonPath('errorCode', 'plugin/other')->assertJsonPath('data.id', 'acme/two');
    expect(Schema::hasTable('acme_two'))->toBeFalse()
        ->and(File::get(storage_path('plugins/acme-one/plugin.json')))->toContain('AcmeOne');

    $this->post('/api/plugins/acme-one/update', ['plugin' => pluginArchive('acme/one', 'AcmeOne', 'acme_more')])->assertOk();
    expect(Schema::hasTable('acme_more'))->toBeTrue();

    $this->post('/api/plugins/acme-none/update', ['plugin' => pluginArchive('acme/none', 'AcmeNone', 'acme_none')])->assertNotFound();
});

it('puts the former version back when the new one cannot be loaded', function () {
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/kept', 'AcmeKept', 'acme_kept')])->assertOk();

    // Its class is not where its plugin.json says
    $bad = pluginArchive('acme/kept', 'AcmeKept', 'acme_kept');
    $zip = new ZipArchive;
    $zip->open($bad->getPathname());
    $zip->addFromString('plugin.json', json_encode(['id' => 'acme/kept', 'version' => '2.0.0', 'plugin' => 'AcmeKept\\Nowhere']));
    $zip->close();

    $this->post('/api/plugins/acme-kept/update', ['plugin' => $bad])->assertStatus(422)->assertJsonPath('errorCode', 'plugin/invalid');
    expect(File::get(storage_path('plugins/acme-kept/plugin.json')))->toContain('1.0.0');
});

it('refuses an archive that is not a plugin, and leaves nothing behind', function () {
    $this->post('/api/plugins/install', ['plugin' => notAPlugin()])->assertStatus(422)->assertJsonPath('errorCode', 'plugin/invalid');

    expect(glob(storage_path('tmp/plugin_*')))->toBe([]);
});

it('removes the tables of a plugin, and only these, whatever was installed after it', function () {
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/first', 'AcmeFirst', 'acme_first')])->assertOk();
    $this->post('/api/plugins/install', ['plugin' => pluginArchive('acme/last', 'AcmeLast', 'acme_last')])->assertOk();

    $this->deleteJson('/api/plugins/acme-first/uninstall')->assertOk();

    expect(Schema::hasTable('acme_first'))->toBeFalse()
        ->and(Schema::hasTable('acme_last'))->toBeTrue()
        ->and(Schema::hasTable('users'))->toBeTrue();
});

it('keeps the sources of a plugin being written, which the site only has a link to', function () {
    $sources = sys_get_temp_dir().'/acme-sources-'.uniqid();
    File::ensureDirectoryExists("$sources/src");
    File::put("$sources/src/Main.php", '<?php');
    File::put("$sources/plugin.json", json_encode(['id' => 'acme/linked', 'version' => '1.0.0', 'plugin' => 'AcmeLinked\\Main']));

    try {
        foreach (['uninstall', 'update'] as $action) {
            File::ensureDirectoryExists(storage_path('plugins'));
            symlink($sources, storage_path('plugins/acme-linked'));

            $action === 'uninstall'
                ? $this->deleteJson('/api/plugins/acme-linked/uninstall')->assertOk()
                : $this->post('/api/plugins/acme-linked/update', ['plugin' => pluginArchive('acme/linked', 'AcmeLinked', 'acme_linked')])->assertOk();

            expect(is_link(storage_path('plugins/acme-linked')))->toBeFalse()
                ->and(File::get("$sources/src/Main.php"))->toBe('<?php');
        }
    } finally {
        File::deleteDirectory($sources);
    }
});
