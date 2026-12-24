<?php

// What a plugin does wrong must stay its own problem: the site keeps working, and
// what fails leaves the files and the tables as they were.

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

/**
 * An archive of a plugin whose class is Plg{Name}\Main.
 *
 * @param  array<string, mixed>  $manifest
 * @param  array<string, string>  $files  with their path in the archive
 */
function plgArchive(string $name, array $manifest = [], string $boot = '', array $files = []): UploadedFile
{
    $class = 'Plg'.ucfirst($name);
    $path = tempnam(sys_get_temp_dir(), 'plugin');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('plugin.json', json_encode($manifest + [
        'id' => "plg/$name", 'name' => $name, 'description' => '', 'version' => '1.0.0', 'plugin' => "$class\\Main", 'autoload' => ['psr-4' => ["$class\\" => 'src/']],
    ]));

    foreach ($files + ['backend/src/Main.php' => "<?php namespace $class;
        class Main implements \\Creopse\\Creopse\\Contracts\\PluginInterface {
            public function getId(): string { return 'plg/$name'; }
            public function getVersion(): string { return '1.0.0'; }
            public function getDependencies(): array { return []; }
            public function boot(\\Creopse\\Creopse\\PluginManager \$manager): void { $boot }
        }"] as $file => $content) {
        $zip->addFromString($file, $content);
    }
    $zip->close();

    return UploadedFile::fake()->createWithContent('plugin.zip', file_get_contents($path));
}

function plgMigration(string $table, string $up = ''): string
{
    return "<?php return new class extends \\Illuminate\\Database\\Migrations\\Migration {
        public function up(): void { $up \\Illuminate\\Support\\Facades\\Schema::create('$table', fn (\$table) => \$table->id()); }
        public function down(): void { \\Illuminate\\Support\\Facades\\Schema::dropIfExists('$table'); }
    };";
}

/** The next request: the plugins are looked for and started again. */
function plgRestart(): PluginManager
{
    $manager = new PluginManager(app());
    app()->instance(PluginManager::class, $manager);
    // The routes keep the controller of the former request, with its manager
    collect(Route::getRoutes()->getRoutes())->each->flushController();
    $manager->discoverAll();
    $manager->bootAll();

    return $manager;
}

function plgInstall(string $name, array $manifest = [], string $boot = '', array $files = [], bool $enable = true): void
{
    test()->post('/api/plugins/install', ['plugin' => plgArchive($name, $manifest, $boot, $files)])->assertOk();

    if ($enable) {
        test()->putJson("/api/plugins/plg-$name/enable")->assertOk();
        plgRestart();
    }
}

$clean = function () {
    foreach ([storage_path('plugins'), public_path('creopse/plugins')] as $folder) {
        foreach ([...glob("$folder/plg-*") ?: [], ...glob("$folder/.backup-plg-*") ?: []] as $plugin) {
            File::deleteDirectory($plugin);
        }
    }
    File::deleteDirectory(storage_path('tmp'));
    File::delete(array_map(fn ($file) => storage_path("plugins/.$file.json"), ['active', 'errors', 'permissions', 'reported']));
};

beforeEach(function () use ($clean) {
    $clean();
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionList::MANAGE_PLUGINS->value);
    Sanctum::actingAs($manager, ['*']);
});
afterEach($clean);

// -----------------------------------------------------------------------------
// Updates
// -----------------------------------------------------------------------------

it('leaves a disabled plugin disabled when it is updated, and an active one active', function () {
    plgInstall('off', enable: false);
    plgInstall('on');

    foreach (['off', 'on'] as $name) {
        $this->post("/api/plugins/plg-$name/update", ['plugin' => plgArchive($name, ['version' => '1.1.0'])])->assertOk();
    }

    $plugins = collect($this->getJson('/api/plugins')->json('data'))->keyBy('id');

    expect($plugins->map(fn ($plugin) => [$plugin['version'], $plugin['active']])->all())
        ->toBe(['plg-off' => ['1.1.0', false], 'plg-on' => ['1.1.0', true]]);
});

it('refuses a version with an error in its code, before anything is replaced', function () {
    plgInstall('syntax');

    $this->post('/api/plugins/plg-syntax/update', ['plugin' => plgArchive('syntax', ['version' => '2.0.0'], files: [
        'backend/src/Http/Broken.php' => "<?php\nclass Broken {\n  public function (\n}",
    ])])->assertStatus(422)->assertJsonPath('errorCode', 'plugin/broken')
        ->assertJson(fn ($json) => $json->where('data.message', fn ($message) => str_starts_with($message, 'src/Http/Broken.php, line 3'))->etc());

    expect(File::get(storage_path('plugins/plg-syntax/plugin.json')))->toContain('1.0.0')
        ->and(plgRestart()->hasPlugin('plg/syntax'))->toBeTrue();
});

it('undoes the migrations of an update that fails, and only these', function () {
    plgInstall('tables', files: ['backend/database/migrations/2020_01_01_000001_a.php' => plgMigration('plg_first')]);
    DB::table('plg_first')->insert(['id' => 7]);

    $this->post('/api/plugins/plg-tables/update', ['plugin' => plgArchive('tables', ['version' => '2.0.0'], files: [
        'backend/database/migrations/2020_01_01_000001_a.php' => plgMigration('plg_first'),
        'backend/database/migrations/2020_01_01_000002_b.php' => plgMigration('plg_second'),
        'backend/database/migrations/2020_01_01_000003_c.php' => plgMigration('plg_third', "throw new \\Exception('No');"),
        'frontend/assets/New.js' => '//',
    ])])->assertStatus(500)->assertJsonPath('errorCode', 'plugin/migration_failed');

    expect(Schema::hasTable('plg_second'))->toBeFalse()
        ->and(DB::table('plg_first')->pluck('id')->all())->toBe([7])
        ->and(DB::table('migrations')->where('migration', 'like', '2020_01_01_00000%')->pluck('migration')->all())->toBe(['2020_01_01_000001_a'])
        ->and(File::get(storage_path('plugins/plg-tables/plugin.json')))->toContain('1.0.0')
        ->and(is_dir(public_path('creopse/plugins/plg-tables')))->toBeFalse()
        ->and(glob(storage_path('plugins/.backup-*')))->toBe([]);
});

it('takes away the files that the new version no longer has', function () {
    plgInstall('files', files: ['frontend/assets/Old.js' => '//', 'backend/src/Old.php' => '<?php']);

    $this->post('/api/plugins/plg-files/update', ['plugin' => plgArchive('files', ['version' => '2.0.0'])])->assertOk();

    expect(is_dir(public_path('creopse/plugins/plg-files')))->toBeFalse()
        ->and(is_file(storage_path('plugins/plg-files/src/Old.php')))->toBeFalse();
});

// -----------------------------------------------------------------------------
// Start
// -----------------------------------------------------------------------------

it('keeps the routes of the site when those of a plugin fail', function () {
    plgInstall('routes', boot: "\$manager->registerRoutes(__DIR__.'/../routes.php');", files: [
        'backend/routes.php' => "<?php \\Route::prefix('inside')->group(function () { throw new \\Exception('No route'); });",
    ]);

    Route::get('page-of-the-site', fn () => 'Hello');

    $this->get('/page-of-the-site')->assertOk()->assertSee('Hello');
    $this->getJson('/api/plugins')->assertOk()->assertJsonPath('data.0.active', true)->assertJsonPath('data.0.error', 'No route');
});

it('writes the error of a plugin that cannot start once, not at every request', function () {
    Exceptions::fake();
    plgInstall('broken', boot: "throw new \\Exception('No boot');");
    foreach (range(1, 3) as $request) {
        plgRestart();
    }
    Exceptions::assertReportedCount(1);
    $this->getJson('/api/plugins')->assertOk()->assertJsonPath('data.0.error', 'No boot');

    // The author worked on it, and it still fails
    touch(storage_path('plugins/plg-broken/plugin.json'), time() + 10);
    clearstatcache();
    plgRestart();
    plgRestart();
    Exceptions::assertReportedCount(2);

    // The log of the next day has it too
    $file = storage_path('plugins/.reported.json');
    $reported = json_decode(File::get($file), true);
    $reported['plg-broken']['at'] -= 86401;
    File::put($file, json_encode($reported));
    plgRestart();
    Exceptions::assertReportedCount(3);
});

it('shows a plugin whose plugin.json is wrong, and stays silent when it is disabled', function (string $json, string $error) {
    Exceptions::fake();
    File::ensureDirectoryExists(storage_path('plugins/plg-wrong'));
    File::put(storage_path('plugins/plg-wrong/plugin.json'), $json);

    plgRestart();
    Exceptions::assertReportedCount(0);
    $this->getJson('/api/plugins')->assertOk()
        ->assertJsonPath('data.0.id', 'plg-wrong')->assertJsonPath('data.0.active', false)->assertJsonPath('data.0.error', null);

    app(PluginManager::class)->setActive('plg-wrong', true);
    plgRestart();
    plgRestart();
    Exceptions::assertReportedCount(1);
    $this->getJson('/api/plugins/plg-wrong')->assertOk()
        ->assertJsonPath('data.active', true)->assertJsonPath('data.name', 'plg-wrong')->assertJsonPath('data.error', $error);

    $this->putJson('/api/plugins/plg-wrong/disable')->assertOk();
})->with([
    'no class' => ['{"id": "plg/wrong", "version": "1.0.0"}', 'Missing [plugin] in plugin.json.'],
    'not JSON' => ['{"id": "plg/wrong",', 'The plugin.json file is not valid JSON.'],
]);

it('disables a plugin that PHP cannot recover from', function () {
    $folder = storage_path('plugins/plg-fatal');
    File::ensureDirectoryExists("$folder/src");
    File::put("$folder/plugin.json", json_encode(['id' => 'plg/fatal', 'name' => 'fatal', 'version' => '1.0.0', 'plugin' => 'PlgFatal\\Main', 'autoload' => ['psr-4' => ['PlgFatal\\' => 'src/']]]));
    // The methods of the interface are missing
    File::put("$folder/src/Main.php", '<?php namespace PlgFatal; class Main implements \Creopse\Creopse\Contracts\PluginInterface {}');
    app(PluginManager::class)->setActive('plg/fatal', true);

    // The error ends the process
    $script = 'require $argv[1]."/vendor/autoload.php"; $app = new Illuminate\Foundation\Application($argv[2]); $app->useStoragePath($argv[3]);
        Illuminate\Support\Facades\Facade::setFacadeApplication($app); $app->singleton("files", fn () => new Illuminate\Filesystem\Filesystem);
        (new Creopse\Creopse\PluginManager($app))->discoverAll(); echo "still there";';
    $run = fn () => (new Process([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-r', $script, dirname(__DIR__, 2), base_path(), storage_path()]));

    $first = $run();
    $first->run();
    expect($first->getOutput())->not->toContain('still there')
        ->and(app(PluginManager::class)->isActive('plg/fatal'))->toBeFalse()
        ->and(app(PluginManager::class)->errorOf('plg/fatal'))->toContain('abstract method');

    $second = $run();
    $second->run();
    expect($second->getOutput())->toContain('still there');
});

// -----------------------------------------------------------------------------
// Versions and dependencies
// -----------------------------------------------------------------------------

it('refuses a plugin made for a newer version of Creopse', function (string $current, bool $accepted) {
    $manager = Mockery::mock(PluginManager::class, [$this->app])->makePartial();
    $manager->shouldReceive('coreVersion')->andReturn($current);
    $this->app->instance(PluginManager::class, $manager);

    $answer = $this->post('/api/plugins/install', ['plugin' => plgArchive('newer', ['extra' => ['min-core-version' => '0.4.0']])]);

    $accepted
        ? $answer->assertOk()
        : $answer->assertStatus(422)->assertJsonPath('errorCode', 'plugin/needs_core')->assertJsonPath('data', ['needs' => '0.4.0', 'current' => $current]);
    expect(is_dir(storage_path('plugins/plg-newer')))->toBe($accepted);
})->with([['0.3.9', false], ['0.4.0', true], ['1.0.0', true]]);

it('starts the plugins that others need first, whatever their names', function () {
    plgInstall('zeta', ['version' => '1.4.0']);
    plgInstall('alpha', ['dependencies' => ['plg/zeta' => '^1.2']]);

    expect(array_keys(plgRestart()->getAll()))->toBe(['plg/zeta', 'plg/alpha']);
});

it('only enables a plugin once those it needs run, in the right version', function () {
    plgInstall('base', enable: false);
    plgInstall('user', ['dependencies' => ['plg/base' => '^2.0']], enable: false);

    $this->putJson('/api/plugins/plg-user/enable')->assertStatus(422)->assertJsonPath('errorCode', 'plugin/needs')
        ->assertJsonPath('data', ['id' => 'plg-base', 'needs' => '^2.0', 'found' => null]);

    $this->putJson('/api/plugins/plg-base/enable')->assertOk();
    plgRestart();
    $this->putJson('/api/plugins/plg-user/enable')->assertStatus(422)->assertJsonPath('data.found', '1.0.0');

    $this->post('/api/plugins/plg-base/update', ['plugin' => plgArchive('base', ['version' => '2.3.0'])])->assertOk();
    plgRestart();
    $this->putJson('/api/plugins/plg-user/enable')->assertOk();
});

it('keeps a plugin that others need', function () {
    plgInstall('needed');
    plgInstall('needing', ['dependencies' => ['plg/needed' => '^1.0']]);

    $refused = fn ($answer) => $answer->assertStatus(422)->assertJsonPath('errorCode', 'plugin/needed_by')->assertJsonPath('data.plugins', ['plg-needing']);

    $refused($this->putJson('/api/plugins/plg-needed/disable'));
    $refused($this->deleteJson('/api/plugins/plg-needed/uninstall'));
    $refused($this->post('/api/plugins/plg-needed/update', ['plugin' => plgArchive('needed', ['version' => '2.0.0'])]));
    $this->post('/api/plugins/plg-needed/update', ['plugin' => plgArchive('needed', ['version' => '1.9.0'])])->assertOk();

    $this->putJson('/api/plugins/plg-needing/disable')->assertOk();
    plgRestart();
    $this->putJson('/api/plugins/plg-needed/disable')->assertOk();
});

it('leaves out two plugins that need each other', function () {
    plgInstall('one', enable: false);
    plgInstall('two', ['dependencies' => ['plg/one' => '*']], enable: false);
    File::put(storage_path('plugins/plg-one/plugin.json'), json_encode(['dependencies' => ['plg/two' => '*']] + json_decode(File::get(storage_path('plugins/plg-one/plugin.json')), true)));
    app(PluginManager::class)->setActive('plg/one', true);
    app(PluginManager::class)->setActive('plg/two', true);

    $manager = plgRestart();

    expect($manager->getAll())->toBe([])->and($manager->errorOf('plg/one'))->toContain('plg-two');
});

// -----------------------------------------------------------------------------
// Permissions and routes
// -----------------------------------------------------------------------------

it('takes the permissions of a plugin away with it, but not those it did not bring', function () {
    Permission::create(['name' => 'plg.already-there', 'guard_name' => 'admin']);
    plgInstall('rights', boot: "\$manager->registerPermissions([['name' => 'plg.own'], ['name' => 'plg.already-there'], ['name' => 'manage-content']]);");

    $role = Role::create(['name' => 'editor', 'guard_name' => 'admin']);
    $role->givePermissionTo('plg.own');

    // Kept while it is only disabled, with who holds it
    $this->putJson('/api/plugins/plg-rights/disable')->assertOk();
    expect($role->fresh()->hasPermissionTo('plg.own'))->toBeTrue()
        ->and(app(PluginManager::class)->getRegisteredPermissions())->toContain('plg.own');

    $this->deleteJson('/api/plugins/plg-rights/uninstall')->assertOk();
    expect(Permission::whereIn('name', ['plg.own', 'plg.already-there', 'manage-content'])->pluck('name')->sort()->values()->all())
        ->toBe(['manage-content', 'plg.already-there']);
});

it('asks nothing to the database for permissions it already knows', function () {
    plgInstall('quiet', boot: "\$manager->registerPermissions([['name' => 'plg.quiet']]);");
    Permission::where('name', 'plg.quiet')->firstOrFail();
    plgRestart();

    DB::enableQueryLog();
    plgRestart();

    expect(DB::getQueryLog())->toBe([]);
});

it('protects the routes of a plugin like those of Creopse', function () {
    plgInstall('api', boot: "\$manager->registerRoutes(__DIR__.'/../routes.php');", files: [
        'backend/routes.php' => "<?php \\Route::middleware('auth:sanctum')->get('plg/hello', fn () => ['hello' => 'you']);",
    ]);

    $this->getJson('/api/plg/hello')->assertOk()->assertHeader('X-RateLimit-Limit');

    Sanctum::actingAs(User::factory()->create(['account_status' => AccountStatus::DISABLED->value]), ['*']);
    $this->getJson('/api/plg/hello')->assertForbidden()->assertJsonPath('errorCode', 'auth/user_disabled');
});
