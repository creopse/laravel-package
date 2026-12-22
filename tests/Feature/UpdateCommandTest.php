<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->publishes = ServiceProvider::$publishes;
    $this->publishGroups = ServiceProvider::$publishGroups;
    $this->skeleton = base_path();

    // Never update the shared testbench skeleton
    $this->project = sys_get_temp_dir().'/creopse-update-'.uniqid();
    foreach (['config', 'resources/js', 'routes', 'bootstrap/cache', 'database/migrations', 'public/creopse/assets', 'public/creopse/plugins/shop', 'storage/app/public', 'storage/framework/views'] as $folder) {
        File::ensureDirectoryExists("{$this->project}/{$folder}");
    }
    app()->setBasePath($this->project);
    $move = fn (array $paths) => array_map(fn ($path) => str_replace($this->skeleton, $this->project, $path), $paths);
    ServiceProvider::$publishes = array_map($move, $this->publishes);
    ServiceProvider::$publishGroups = array_map($move, $this->publishGroups);
    config(['view.compiled' => storage_path('framework/views')]);

    $this->mine = [
        config_path('creopse.php') => '<?php return []; // mine',
        base_path('.env') => "APP_KEY=base64:mine\n",
        base_path('package.json') => '{"name":"mine"}',
        base_path('routes/web.php') => '<?php // mine',
        resource_path('js/mine.ts') => 'mine',
        public_path('creopse/config.jsonc') => '{"apiBaseUrl": "https://my-site.test"} // mine',
        public_path('creopse/.htaccess') => '# mine',
        public_path('creopse/plugins/shop/index.js') => 'mine',
    ];
    foreach ($this->mine as $path => $content) {
        File::put($path, $content);
    }

    expect(public_path('creopse'))->toStartWith(sys_get_temp_dir());
});

afterEach(function () {
    app()->setBasePath($this->skeleton);
    ServiceProvider::$publishes = $this->publishes;
    ServiceProvider::$publishGroups = $this->publishGroups;
    File::deleteDirectory($this->project);
});

it('replaces the admin panel and nothing of the site', function () {
    File::put(public_path('creopse/index.html'), 'old');
    File::put(public_path('creopse/assets/Old-12345678.js'), 'old');

    $this->artisan('creopse:update --no-interaction')->assertSuccessful();

    $source = dirname(__DIR__, 2).'/creopse';
    expect(File::get(public_path('creopse/index.html')))->toBe(File::get("$source/index.html"))
        ->and(File::exists(public_path('creopse/assets/Old-12345678.js')))->toBeFalse()
        ->and(count(File::allFiles(public_path('creopse/assets'))))->toBe(count(File::allFiles("$source/assets")));

    foreach ($this->mine as $path => $content) {
        expect(File::get($path))->toBe($content);
    }
});

it('updates the database and the permissions', function () {
    Schema::drop('menu_settings');
    DB::table('migrations')->where('migration', 'like', '%create_menu_settings_table')->delete();
    Permission::query()->where('name', 'manage-news')->delete();
    $before = Permission::count();

    $this->artisan('creopse:update --no-interaction')->assertSuccessful();

    expect(Schema::hasTable('menu_settings'))->toBeTrue()
        ->and(Permission::count())->toBeGreaterThan($before);
});

it('leaves the database alone with --no-migrate', function () {
    Schema::drop('menu_settings');
    DB::table('migrations')->where('migration', 'like', '%create_menu_settings_table')->delete();

    $this->artisan('creopse:update --no-migrate')->assertSuccessful();

    expect(Schema::hasTable('menu_settings'))->toBeFalse();
});

it('refuses a project without Creopse', function () {
    File::delete(config_path('creopse.php'));

    $this->artisan('creopse:update')->assertFailed();

    expect(File::exists(public_path('creopse/index.html')))->toBeFalse();
});

it('removes only a robots.txt without rules', function (string $content, bool $kept) {
    File::put(public_path('robots.txt'), $content);

    $this->artisan('creopse:update --no-migrate')->assertSuccessful();

    expect(File::exists(public_path('robots.txt')))->toBe($kept);
})->with([
    'the one of Laravel' => ["User-agent: *\nDisallow:\n", false],
    'a closed site' => ["User-agent: *\nDisallow: /\n", true],
    'more rules' => ["User-agent: *\nDisallow:\n\nUser-agent: GPTBot\nDisallow: /\n", true],
]);
