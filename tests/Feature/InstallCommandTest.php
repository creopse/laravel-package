<?php

use Creopse\Creopse\Console\Commands\Install;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

/**
 * The installer, without running pnpm and composer.
 */
class InstallWithoutProcesses extends Install
{
    // Stand-ins: the real keys must not be written anywhere
    protected const LEAKED_APP_KEY_HASHES = [
        '0cec38898d02ef26ef01a69c98fb9fb7febd853ba7872abc24c1e8a93a92429e',
        'b103752ec02150ad6abbd7aa119b8de19b3cc449e08a83fda4b2730639d5bc07',
    ];

    /** @var array<int, string> */
    public static array $ran = [];

    public static bool $hasTerminal = true;

    protected function canAsk(): bool
    {
        return self::$hasTerminal;
    }

    protected function runProcess(array $command): void
    {
        self::$ran[] = implode(' ', $command);
    }
}

beforeEach(function () {
    $this->publishes = ServiceProvider::$publishes;
    $this->publishGroups = ServiceProvider::$publishGroups;
    $this->skeleton = base_path();

    // Never install over the shared testbench skeleton
    $this->project = sys_get_temp_dir().'/creopse-install-'.uniqid();
    foreach (['config', 'resources', 'routes', 'bootstrap/cache', 'database/migrations', 'database/seeders', 'public', 'storage/app/public', 'app'] as $folder) {
        File::ensureDirectoryExists("{$this->project}/{$folder}");
    }
    app()->setBasePath($this->project);
    // Publish destinations were resolved at boot, with the skeleton's path
    $move = fn (array $paths) => array_map(fn ($path) => str_replace($this->skeleton, $this->project, $path), $paths);
    ServiceProvider::$publishes = array_map($move, $this->publishes);
    ServiceProvider::$publishGroups = array_map($move, $this->publishGroups);
    config(['filesystems.links' => [public_path('storage') => storage_path('app/public')]]);

    InstallWithoutProcesses::$ran = [];
    InstallWithoutProcesses::$hasTerminal = true;
    app(Kernel::class)->registerCommand(app(InstallWithoutProcesses::class));

    File::put(base_path('.env'), "APP_KEY=base64:mine\nDB_DATABASE=my_site\n");
    File::put(base_path('.npmrc'), "ignore-scripts=true\n");
    File::put(base_path('composer.json'), '{"require":{"my/package":"^1.0"}}');
    File::put(base_path('routes/web.php'), '<?php // mine');
    File::put(base_path('resources/mine.txt'), 'mine');
    File::put(database_path('migrations/2026_01_01_000000_mine.php'), '<?php // mine');

    expect(base_path('.env'))->toStartWith(sys_get_temp_dir());
});

afterEach(function () {
    app()->setBasePath($this->skeleton);
    ServiceProvider::$publishes = $this->publishes;
    ServiceProvider::$publishGroups = $this->publishGroups;
    File::deleteDirectory($this->project);
});

it('gives a new site its own application key and keeps a copy of the previous .env', function () {
    $this->artisan('creopse:install')->assertSuccessful();

    $env = File::get(base_path('.env'));
    preg_match('/^APP_KEY=base64:(.+)$/m', $env, $matches);

    expect(strlen(base64_decode($matches[1])))->toBe(32)
        ->and(File::get(base_path('.env.backup')))->toContain('DB_DATABASE=my_site')
        ->and(InstallWithoutProcesses::$ran)->toBe(['pnpm i', 'composer update']);
});

it('never ships an application key', function () {
    foreach (['env', 'env.example', 'env.production'] as $file) {
        expect(File::get(__DIR__."/../../publishables/files/{$file}"))->toMatch('/^APP_KEY=$/m');
    }
});

it('keeps the files of the project when Creopse is already installed', function () {
    File::put(config_path('creopse.php'), '<?php return [];');

    $this->artisan('creopse:install')
        ->expectsConfirmation('Continue?', 'yes')
        ->assertSuccessful();

    expect(File::get(base_path('.env')))->toBe("APP_KEY=base64:mine\nDB_DATABASE=my_site\n")
        ->and(File::get(base_path('.npmrc')))->toBe("ignore-scripts=true\n")
        ->and(File::get(base_path('composer.json')))->toContain('my/package')
        ->and(File::exists(resource_path('mine.txt')))->toBeFalse()
        ->and(InstallWithoutProcesses::$ran)->toBe(['pnpm i']);
});

it('keeps the settings of the admin panel when updating it', function () {
    File::put(config_path('creopse.php'), '<?php return [];');
    File::ensureDirectoryExists(public_path('creopse'));
    File::put(public_path('creopse/config.jsonc'), '{"apiBaseUrl": "https://my-site.com"}');
    File::put(public_path('creopse/.htaccess'), '# mine');
    File::put(public_path('creopse/index.html'), 'old admin');

    $this->artisan('creopse:install', ['--no-interaction' => true])->assertSuccessful();

    expect(File::get(public_path('creopse/config.jsonc')))->toContain('https://my-site.com')
        ->and(File::get(public_path('creopse/.htaccess')))->toBe('# mine')
        ->and(File::get(public_path('creopse/index.html')))->not->toBe('old admin');
});

it('changes nothing when the reinstallation is not confirmed', function () {
    File::put(config_path('creopse.php'), '<?php return [];');

    $this->artisan('creopse:install')
        ->expectsConfirmation('Continue?', 'no')
        ->assertFailed();

    expect(File::get(resource_path('mine.txt')))->toBe('mine')
        ->and(InstallWithoutProcesses::$ran)->toBe([]);
});

it('refuses to reinstall when the question cannot be displayed', function () {
    File::put(config_path('creopse.php'), '<?php return [];');
    InstallWithoutProcesses::$hasTerminal = false;

    $this->artisan('creopse:install')->assertFailed();

    expect(File::get(resource_path('mine.txt')))->toBe('mine')
        ->and(InstallWithoutProcesses::$ran)->toBe([]);
});

it('reinstalls without a question with --no-interaction', function () {
    File::put(config_path('creopse.php'), '<?php return [];');

    $this->artisan('creopse:install', ['--no-interaction' => true])->assertSuccessful();
});

it('keeps every existing file with --no-force', function () {
    $this->artisan('creopse:install', ['--no-force' => true])->assertSuccessful();

    expect(File::get(base_path('.env')))->toContain('DB_DATABASE=my_site')
        ->and(File::get(base_path('routes/web.php')))->toBe('<?php // mine')
        ->and(File::get(resource_path('mine.txt')))->toBe('mine')
        ->and(File::exists(database_path('migrations/2026_01_01_000000_mine.php')))->toBeTrue()
        ->and(File::exists(config_path('creopse.php')))->toBeTrue()
        ->and(InstallWithoutProcesses::$ran)->toBe(['pnpm i']);
});

it('warns when the site uses one of the public keys, without replacing it', function (string $line) {
    File::put(base_path('.env'), $line."\n");

    $this->artisan('creopse:install', ['--no-force' => true])
        ->expectsOutputToContain('public APP_KEY')
        ->assertSuccessful();

    expect(File::get(base_path('.env')))->toBe($line."\n");
})->with(['APP_KEY=base64:first', 'APP_KEY="base64:second"']);

it('does not warn about a key of its own', function () {
    $this->artisan('creopse:install', ['--no-force' => true])
        ->doesntExpectOutputToContain('public APP_KEY')
        ->assertSuccessful();
});

it('finishes when the cache is in a database that was never migrated', function () {
    config(['cache.default' => 'database', 'cache.stores.database.table' => 'missing_cache']);

    $this->artisan('creopse:install', ['--no-interaction' => true])
        ->expectsOutputToContain('The cache could not be cleared')
        ->expectsOutputToContain('installation completed successfully')
        ->assertSuccessful();
});
