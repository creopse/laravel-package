<?php

// What a plugin can add to Creopse, and how it is managed from a terminal.

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\Backups\Backups;
use Creopse\Creopse\Services\PluginSettings;
use Creopse\Creopse\Support\PluginManifest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The files of a plugin whose class is Kit{Name}\Main and extends the one of Creopse.
 *
 * @param  array<string, mixed>  $manifest
 * @param  array<string, string>  $files
 * @return array<string, string> by path
 */
function kitFiles(string $name, array $manifest = [], string $boot = '', array $files = []): array
{
    $class = 'Kit'.ucfirst($name);

    return $files + [
        'plugin.json' => json_encode($manifest + ['id' => "kit/$name", 'name' => $name, 'version' => '1.0.0', 'plugin' => "$class\\Main", 'autoload' => ['psr-4' => ["$class\\" => 'src/']]]),
        'src/Main.php' => "<?php namespace $class;
            class Main extends \\Creopse\\Creopse\\Plugin {
                public function boot(\\Creopse\\Creopse\\PluginManager \$manager): void { parent::boot(\$manager); $boot }
            }",
    ];
}

function kitZip(string $name, mixed ...$rest): string
{
    $zip = new ZipArchive;
    $zip->open($path = tempnam(sys_get_temp_dir(), 'kit'), ZipArchive::OVERWRITE);
    foreach (kitFiles($name, ...$rest) as $file => $content) {
        $zip->addFromString($file === 'plugin.json' || str_starts_with($file, 'frontend/') ? $file : "backend/$file", $content);
    }
    $zip->close();

    return $path;
}

function kitInstall(string $name, mixed ...$rest): PluginManager
{
    test()->artisan('plugin:install', ['file' => kitZip($name, ...$rest)])->assertSuccessful();

    return kitRestart();
}

function kitRestart(): PluginManager
{
    $manager = new PluginManager(app());
    app()->instance(PluginManager::class, $manager);
    app()->forgetInstance(PluginSettings::class);
    collect(Route::getRoutes()->getRoutes())->each->flushController();
    $manager->discoverAll();
    $manager->bootAll();
    Route::getRoutes()->refreshNameLookups();

    return $manager;
}

function kitTable(string $table): string
{
    return "<?php return new class extends \\Illuminate\\Database\\Migrations\\Migration {
        public function up(): void { \\Illuminate\\Support\\Facades\\Schema::create('$table', fn (\$t) => \$t->id()); }
        public function down(): void { \\Illuminate\\Support\\Facades\\Schema::dropIfExists('$table'); }
    };";
}

function kitUser(PermissionList|string ...$permissions): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value ?? $permission, $permissions));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

$clean = function () {
    foreach ([storage_path('plugins'), public_path('creopse/plugins')] as $folder) {
        foreach (glob("$folder/kit-*") ?: [] as $plugin) {
            is_link($plugin) ? unlink($plugin) : File::deleteDirectory($plugin);
        }
        // glob() does not see a link that leads nowhere
        foreach (is_dir($folder) ? scandir($folder) : [] as $name) {
            str_starts_with($name, 'kit-') && is_link("$folder/$name") && unlink("$folder/$name");
        }
    }
    File::deleteDirectory(storage_path('framework/testing/kit'));
    File::delete(array_map(fn ($file) => storage_path("plugins/.$file.json"), ['active', 'errors', 'permissions']));
    Schema::dropIfExists('kit_orders');
};
beforeEach($clean);
afterEach($clean);

// -----------------------------------------------------------------------------
// What it adds
// -----------------------------------------------------------------------------

it('finds the files of a plugin where they are expected', function () {
    $manager = kitInstall('files', files: [
        'routes/api.php' => "<?php Route::get('kit/files', fn () => config('kit-files.greeting'));",
        'routes/web.php' => "<?php Route::get('/kit-page', fn () => view('kit-files::page'));",
        'config/config.php' => "<?php return ['greeting' => 'Hello'];",
        'resources/views/page.blade.php' => '<p>{{ __("kit-files::shop.title") }}</p>',
        'lang/en/shop.php' => "<?php return ['title' => 'The shop'];",
        'database/migrations/2020_01_01_000001_a.php' => kitTable('kit_orders'),
    ]);

    expect($manager->errorOf('kit/files'))->toBeNull()
        ->and($this->get('/api/kit/files')->assertOk()->content())->toBe('Hello')
        ->and($this->get('/kit-page')->assertOk()->content())->toBe('<p>The shop</p>')
        ->and(Schema::hasTable('kit_orders'))->toBeTrue()
        ->and($manager->getAll()['kit/files']->getVersion())->toBe('1.0.0');
});

it('runs the commands and the tasks of a plugin', function () {
    kitInstall('tasks', boot: '$manager->registerCommands([Greet::class]);
        $manager->schedule(fn ($schedule) => $schedule->command("kit:greet")->dailyAt("05:00"));', files: [
        'src/Greet.php' => '<?php namespace KitTasks; class Greet extends \Illuminate\Console\Command {
            protected $signature = "kit:greet"; public function handle(): int { $this->info("Hello from the kit"); return 0; } }',
    ]);
    // The console was already started by the installation
    app(Kernel::class)->setArtisan(null);

    $this->artisan('kit:greet')->expectsOutputToContain('Hello from the kit')->assertSuccessful();
    expect(collect(app(Schedule::class)->events())->contains(fn ($task) => str_contains((string) $task->command, 'kit:greet') && $task->expression === '0 5 * * *'))->toBeTrue();
});

it('adds the results of the plugins to the search, without those of one that breaks', function () {
    kitInstall('finds', boot: '$manager->registerSearch(fn (string $query, $user) => $user->can("manage-content")
        ? array_fill(0, 9, ["title" => ["en" => "Order $query"], "path" => "/orders?id=3"]) : []);');
    kitInstall('breaks', boot: '$manager->registerSearch(fn () => throw new \Exception("No"));');
    kitUser(PermissionList::MANAGE_CONTENT);

    $found = $this->getJson('/api/search?query=ada')->assertOk()->json('data.plugins');
    expect($found)->toHaveCount(5)
        ->and($found[0])->toMatchArray(['plugin' => 'kit-finds', 'title' => ['en' => 'Order ada'], 'path' => '/kit-finds/orders?id=3'])
        // It runs, whatever its search does
        ->and(app(PluginManager::class)->errorOf('kit-breaks'))->toBeNull();

    kitUser(PermissionList::VIEW_USERS);
    expect($this->getJson('/api/search?query=ada')->assertOk()->json('data.plugins'))->toBe([]);
});

it('gives the panel what each account may open', function () {
    kitInstall('pages', [
        'pages' => [
            ['name' => 'Home', 'path' => '/home', 'title' => 'Home', 'module' => 'a'],
            ['name' => 'Orders', 'path' => '/orders', 'title' => 'Orders', 'module' => 'b', 'permission' => ['kit.sell', 'manage-users']],
        ],
        'dashboard' => ['module' => 'c', 'permission' => 'kit.sell'], 'settings' => ['module' => 'd'],
        'modules' => ['./Home' => 'h.js', './Orders' => 'o.js', './PluginDashboard' => 'd.js', './PluginSettings' => 's.js', './PluginSetup' => 'i.js'],
    ], '$manager->registerPermissions([["name" => "kit.sell"]]);', ['frontend/h.js' => '//']);

    $seen = function (PermissionList|string ...$permissions) {
        kitUser(PermissionList::VIEW_USERS, ...$permissions);
        $plugin = $this->getJson('/api/plugins/active')->assertOk()->json('data.0');

        return [array_column($plugin['pages'], 'name'), array_keys($plugin['modules']), isset($plugin['settings'])];
    };

    expect($seen())->toBe([[], ['./PluginSetup'], false])
        ->and($seen(PermissionList::MANAGE_CONTENT))->toBe([['Home'], ['./Home', './PluginSetup'], false])
        ->and($seen('kit.sell'))->toBe([['Orders'], ['./Orders', './PluginDashboard', './PluginSetup'], false])
        ->and($seen(PermissionList::MANAGE_APP_SETTINGS))->toBe([[], ['./PluginSettings', './PluginSetup'], true]);

    // The one who installs it can use it at once
    expect(Role::findByName('super-admin', 'admin')->hasPermissionTo('kit.sell'))->toBeTrue();
});

// -----------------------------------------------------------------------------
// Its settings
// -----------------------------------------------------------------------------

$fields = ['settings' => ['fields' => [
    ['key' => 'shop_name', 'label' => ['en' => 'Name'], 'required' => true, 'default' => 'My shop', 'rules' => 'max:10'],
    ['key' => 'apiKey', 'type' => 'secret'],
    ['key' => 'limit', 'type' => 'number', 'default' => 5],
    ['key' => 'open', 'type' => 'boolean'],
    ['key' => 'mode', 'type' => 'select', 'default' => 1, 'options' => [['value' => 1, 'label' => 'One'], ['value' => 2, 'label' => 'Two']]],
]]];

it('stores the settings of a plugin, and never shows its secrets', function () use ($fields) {
    kitInstall('settings', $fields);
    kitUser(PermissionList::MANAGE_APP_SETTINGS);
    $setting = fn (string $key) => app(PluginManager::class)->setting('kit/settings', $key);

    expect(array_map($setting, ['shop_name', 'apiKey', 'limit', 'open', 'mode', 'other']))->toBe(['My shop', null, 5, false, 1, null]);

    $response = $this->putJson('/api/plugins/kit-settings/settings', ['values' => [
        ['key' => 'shop_name', 'value' => 'Ada'], ['key' => 'apiKey', 'value' => 'top-secret'], ['key' => 'open', 'value' => true],
        ['key' => 'mode', 'value' => 2], ['key' => 'unknown', 'value' => 'x'],
    ]])->assertOk();

    expect(array_map($setting, ['shop_name', 'apiKey', 'limit', 'open', 'mode']))->toBe(['Ada', 'top-secret', 5, true, 2])
        ->and($response->content())->not->toContain('top-secret')->not->toContain('max:10')
        ->and(collect($response->json('data'))->firstWhere('key', 'apiKey'))->toMatchArray(['value' => null, 'hasValue' => true])
        ->and(AppSetting::where('key', 'plugin:kit-settings:apiKey')->value('value'))->not->toContain('top-secret')
        ->and(AppSetting::where('key', 'like', '%unknown%')->exists())->toBeFalse()
        // Nor with the settings of the site, where they cannot be changed either
        ->and($this->getJson('/api/app-settings')->assertOk()->content())->not->toContain('plugin:kit');

    // A secret left out stays, an emptied one goes
    $this->putJson('/api/plugins/kit-settings/settings', ['values' => [['key' => 'open', 'value' => false]]])->assertOk();
    expect($setting('apiKey'))->toBe('top-secret');
    $this->putJson('/api/plugins/kit-settings/settings', ['values' => [['key' => 'apiKey', 'value' => '']]])->assertOk();
    expect($setting('apiKey'))->toBeNull();
});

it('refuses a wrong setting, and stores none of the others', function () use ($fields) {
    kitInstall('settings', $fields);
    kitUser(PermissionList::MANAGE_APP_SETTINGS);

    foreach ([['shop_name', 'Much too long a name'], ['shop_name', ''], ['limit', 'many'], ['mode', 3], ['apiKey', ['a']]] as [$key, $value]) {
        $this->putJson('/api/plugins/kit-settings/settings', ['values' => [['key' => 'open', 'value' => true], ['key' => $key, 'value' => $value]]])
            ->assertStatus(422);
    }

    expect(AppSetting::where('key', 'like', 'plugin:%')->exists())->toBeFalse();

    // Named as on the screen
    $this->putJson('/api/plugins/kit-settings/settings', ['values' => [['key' => 'shop_name', 'value' => '']]])
        ->assertStatus(422)->assertJsonFragment(['message' => 'The Name field is required.']);
});

it('gives the settings of a plugin to those who have the right permission', function () use ($fields) {
    kitInstall('settings', $fields);
    $this->getJson('/api/plugins/kit-settings/settings')->assertUnauthorized();
    kitUser(PermissionList::MANAGE_CONTENT);
    $this->getJson('/api/plugins/kit-settings/settings')->assertForbidden();
    $this->putJson('/api/plugins/kit-settings/settings', ['values' => [['key' => 'open', 'value' => true]]])->assertForbidden();

    $fields['settings']['permission'] = 'kit.settings';
    kitInstall('own', $fields, '$manager->registerPermissions([["name" => "kit.settings"]]);');
    kitUser(PermissionList::MANAGE_APP_SETTINGS);
    $this->getJson('/api/plugins/kit-own/settings')->assertForbidden();
    kitUser('kit.settings');
    $this->getJson('/api/plugins/kit-own/settings')->assertOk();

    $this->artisan('plugin:disable', ['plugin' => 'kit/own'])->assertSuccessful();
    kitRestart();
    $this->getJson('/api/plugins/kit-own/settings')->assertNotFound();
});

// -----------------------------------------------------------------------------
// Installing and removing
// -----------------------------------------------------------------------------

it('removes the data of a plugin, or keeps it for the next time', function () use ($fields) {
    $orders = ['database/migrations/2020_01_01_000001_a.php' => kitTable('kit_orders')];
    $install = fn (array $files = []) => kitInstall('shop', $fields, '$manager->registerPermissions([["name" => "kit.sell"]]);', $files + $orders);
    $install();
    DB::table('kit_orders')->insert(['id' => 7]);
    app(PluginSettings::class)->save('kit/shop', ['apiKey' => 'secret']);

    kitUser(PermissionList::MANAGE_PLUGINS);
    $this->deleteJson('/api/plugins/kit-shop/uninstall?keep_data=1')->assertOk();
    expect(is_dir(storage_path('plugins/kit-shop')))->toBeFalse()
        ->and(DB::table('kit_orders')->count())->toBe(1)
        ->and(Permission::where('name', 'kit.sell')->exists())->toBeTrue();

    // An installation that fails must not take the kept data with it
    $this->artisan('plugin:install', ['file' => kitZip('shop', $fields, '', $orders + [
        'database/migrations/2020_01_02_000001_b.php' => '<?php throw new Exception("No");',
    ])])->assertFailed();
    expect(DB::table('kit_orders')->count())->toBe(1);

    $install();
    expect(DB::table('kit_orders')->count())->toBe(1)
        ->and(app(PluginManager::class)->setting('kit-shop', 'apiKey'))->toBe('secret');

    $this->artisan('plugin:uninstall', ['plugin' => 'kit/shop', '--force' => true])->assertSuccessful();
    expect(Schema::hasTable('kit_orders'))->toBeFalse()
        ->and(AppSetting::where('key', 'like', 'plugin:%')->exists())->toBeFalse()
        ->and(Permission::where('name', 'kit.sell')->exists())->toBeFalse();
});

it('manages the plugins from a terminal', function () {
    $this->artisan('plugin:list')->expectsOutputToContain('No plugin is installed')->assertSuccessful();
    $this->artisan('plugin:install', ['file' => kitZip('base'), '--disabled' => true])->assertSuccessful();
    $this->artisan('plugin:list')->expectsOutputToContain('disabled')->assertSuccessful();
    $this->artisan('plugin:install', ['file' => kitZip('base')])->expectsOutputToContain('already installed')->assertFailed();
    $this->artisan('plugin:enable', ['plugin' => 'kit/base'])->assertSuccessful();
    kitRestart();
    kitInstall('top', ['dependencies' => ['kit/base' => '^1.0']]);

    // Another plugin needs it
    $this->artisan('plugin:disable', ['plugin' => 'kit/base'])->expectsOutputToContain('kit-top')->assertFailed();
    $this->artisan('plugin:update', ['file' => kitZip('base', ['version' => '2.0.0'])])->assertFailed();
    $this->artisan('plugin:update', ['file' => kitZip('base', ['version' => '1.2.0'])])->expectsOutputToContain('1.2.0')->assertSuccessful();
    $this->artisan('plugin:disable', ['plugin' => 'kit/base', '--force' => true])->assertSuccessful();

    $this->artisan('plugin:enable', ['plugin' => 'kit/none'])->expectsOutputToContain('is not installed')->assertFailed();
    $this->artisan('plugin:install', ['file' => '/no/file.zip'])->expectsOutputToContain('No file')->assertFailed();
    expect(app(PluginManager::class)->isActive('kit-base'))->toBeFalse();
});

it('uses a plugin being written from its own folder, and leaves its files when it is removed', function () {
    $folder = storage_path('framework/testing/kit');
    foreach (kitFiles('own', ['pages' => [['name' => 'Home', 'path' => '/home', 'title' => 'Home']]], files: ['database/migrations/2020_01_01_000001_a.php' => kitTable('kit_orders')]) as $file => $content) {
        File::ensureDirectoryExists(dirname("$folder/$file"));
        File::put("$folder/$file", $content);
    }

    $this->artisan('plugin:link', ['folder' => $folder])->assertSuccessful();
    $this->artisan('plugin:link', ['folder' => $folder])->assertSuccessful();
    expect(kitRestart()->hasPlugin('kit/own'))->toBeTrue()->and(Schema::hasTable('kit_orders'))->toBeTrue();
    kitUser(PermissionList::MANAGE_PLUGINS, PermissionList::MANAGE_CONTENT);
    $shown = fn () => $this->getJson('/api/plugins/active')->json('data');
    expect($shown())->toBe([]);

    // Its development server
    File::put("$folder/.hot", 'http://localhost:2161');
    Http::fake(['localhost:2161/@creopse/manifest.json' => Http::response(['id' => 'kit/own', 'mode' => 'development', 'modules' => ['./Home' => '@creopse/Home.js'], 'pages' => [['name' => 'Dev']]])]);
    expect($shown()[0])->toMatchArray(['mode' => 'development', 'devUrl' => 'http://localhost:2161/', 'pages' => [['name' => 'Dev']]]);

    // Then what was built
    File::delete("$folder/.hot");
    File::ensureDirectoryExists("$folder/frontend");
    File::put("$folder/frontend/manifest.json", json_encode(['id' => 'kit/own', 'modules' => ['./Home' => 'assets/Home.js']]));
    expect($shown()[0])->toMatchArray(['modules' => ['./Home' => 'assets/Home.js']])->not->toHaveKey('devUrl');

    $this->artisan('plugin:uninstall', ['plugin' => 'kit/own', '--force' => true])->assertSuccessful();
    expect(is_file("$folder/plugin.json"))->toBeTrue()->and(is_link(storage_path('plugins/kit-own')))->toBeFalse();
});

it('puts the plugins of a backup back', function () {
    Storage::fake('local');
    config(['filesystems.disks.local.driver' => 'local']);
    $backups = app(Backups::class);
    $files = ['frontend/assets/a.js' => 'old', 'src/b' => 'x'];
    kitInstall('kept', files: $files);
    kitInstall('gone', files: ['.env.dist' => 'hidden']);
    $name = $backups->create(false);

    $this->artisan('plugin:update', ['file' => kitZip('kept', ['version' => '2.0.0'], files: ['src/New.php' => '<?php '])])->assertSuccessful();
    $this->artisan('plugin:uninstall', ['plugin' => 'kit/gone', '--force' => true])->assertSuccessful();
    $this->artisan('plugin:disable', ['plugin' => 'kit/kept'])->assertSuccessful();
    kitInstall('since');

    ['zip' => $zip] = $backups->open($name);
    expect($backups->restorePlugins($zip))->toBe(2);
    $zip->close();

    expect(File::get(storage_path('plugins/kit-kept/plugin.json')))->toContain('1.0.0')
        ->and(File::exists(storage_path('plugins/kit-kept/src/New.php')))->toBeFalse()
        ->and(File::get(public_path('creopse/plugins/kit-kept/assets/a.js')))->toBe('old')
        ->and(File::exists(storage_path('plugins/kit-gone/.env.dist')))->toBeTrue()
        ->and(array_keys(kitRestart()->getAll()))->toEqualCanonicalizing(['kit/kept', 'kit/gone', 'kit/since']);
});

it('writes nothing outside the folders of the plugins', function () {
    $zip = new ZipArchive;
    $zip->open($path = tempnam(sys_get_temp_dir(), 'kit'), ZipArchive::OVERWRITE);
    foreach (['plugins/kit-evil/backend/../../../evil.php', 'plugins/../evil/backend/a.php', 'plugins/kit-evil/other/a.php', 'plugins/kit-evil/backend/a\\..\\b.php'] as $name) {
        $zip->addFromString($name, 'x');
    }
    $zip->close();
    $zip->open($path);

    expect(app(Backups::class)->restorePlugins($zip))->toBe(0)
        ->and(is_dir(storage_path('plugins/kit-evil')))->toBeFalse();
});

// -----------------------------------------------------------------------------
// Its manifest
// -----------------------------------------------------------------------------

it('says what is wrong in a manifest', function (array $change, string $error) {
    $valid = ['id' => 'acme/shop', 'name' => 'Shop', 'version' => '1.0.0', 'plugin' => 'Acme\\Shop\\ShopPlugin', 'autoload' => ['psr-4' => ['Acme\\Shop\\' => 'src/']]];

    expect(PluginManifest::errors($valid))->toBe([])
        ->and(implode(' ', PluginManifest::errors(array_replace($valid, $change))))->toContain($error);
})->with([
    [['id' => 'Acme Shop'], '"id" must look like'],
    [['version' => 'next'], '"version" must be a version'],
    [['plugin' => null], '"plugin" must be the name of the class'],
    [['autoload' => ['psr-4' => ['Acme\\Shop' => 'src/']]], 'must end with a backslash'],
    [['name' => ['Shop']], '"name" must be a text'],
    [['dependencies' => ['acme/base' => 'latest one']], '"dependencies.acme/base" must be a version constraint'],
    [['extra' => ['min-core-version' => 'soon']], '"extra.min-core-version"'],
    [['pages' => ['name' => 'Home']], '"pages" must be a list'],
    [['pages' => [['name' => 'My page', 'path' => '/a', 'title' => 'A']]], '"pages[0].name" must be a word'],
    [['pages' => [['name' => 'A', 'path' => '/a', 'title' => 'A'], ['name' => 'A', 'path' => '/b', 'title' => 'B']]], 'two pages are named "A"'],
    [['pages' => [['name' => 'A', 'path' => '/', 'title' => 'A']]], '"pages[0].path"'],
    [['pages' => [['name' => 'A', 'path' => '/a']]], '"pages[0].title" is missing'],
    [['pages' => [['name' => 'A', 'path' => '/a', 'title' => 'A', 'permission' => 3]]], '"pages[0].permission"'],
    [['pages' => [['name' => 'A', 'path' => '/a', 'title' => 'A']], 'indexPageName' => 'B'], '"indexPageName" must be the name of a page: A'],
    [['settings' => ['fields' => [['type' => 'text']]]], '"settings.fields[0].key"'],
    [['settings' => ['fields' => [['key' => 'a', 'type' => 'money']]]], 'must be one of: text'],
    [['settings' => ['fields' => [['key' => 'a', 'type' => 'select']]]], '"settings.fields[0].options"'],
    [['settings' => ['fields' => [['key' => 'a', 'type' => 'secret', 'default' => 'x']]]], 'a secret cannot have a default value'],
]);

it('refuses an archive whose manifest is wrong, and says why', function () {
    kitUser(PermissionList::MANAGE_PLUGINS);
    $this->post('/api/plugins/install', ['plugin' => UploadedFile::fake()->createWithContent('a.zip', file_get_contents(kitZip('wrong', ['settings' => ['fields' => [['key' => 'a', 'type' => 'money']]]])))])
        ->assertStatus(422)->assertJsonPath('errorCode', 'plugin/broken')
        ->assertJson(fn ($json) => $json->where('data.message', fn ($message) => str_contains($message, 'settings.fields[0].type'))->etc());

    expect(is_dir(storage_path('plugins/kit-wrong')))->toBeFalse();
});
