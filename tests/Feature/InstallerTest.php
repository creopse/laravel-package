<?php

use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Helpers\EnvFile;
use Creopse\Creopse\Helpers\InstallationState;
use Creopse\Creopse\Models\User;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/creopse-installer-'.uniqid();
    mkdir($this->folder);
    app()->useEnvironmentPath($this->folder);
    file_put_contents(EnvFile::path(), "APP_NAME=Test\nDB_CONNECTION=sqlite\nDB_DATABASE=before\n");

    File::ensureDirectoryExists(dirname(InstallationState::lockPath()));
    File::put(InstallationState::lockPath(), '');
    File::delete(InstallationState::completionMarkerPath());

    $this->configPath = public_path('creopse/config.jsonc');
    $this->panelConfig = File::exists($this->configPath) ? File::get($this->configPath) : null;
});

afterEach(function () {
    File::deleteDirectory($this->folder);
    File::delete([InstallationState::lockPath(), InstallationState::completionMarkerPath()]);
    $this->panelConfig === null ? File::delete($this->configPath) : File::put($this->configPath, $this->panelConfig);
});

function installerEnv(): array
{
    return Dotenv::parse(file_get_contents(EnvFile::path()));
}

const NEW_ADMIN = [
    'firstname' => 'Awa', 'lastname' => 'Mensah', 'email' => 'awa@example.com', 'password' => 'motdepasse1',
];

it('sets a session cookie that browsers accept', function (string $site, string $admin, string $domain, string $secure) {
    $this->postJson('/api/server/configure', ['appUrl' => $site, 'adminUrl' => $admin])->assertOk();

    expect(installerEnv())->toMatchArray(['SESSION_DOMAIN' => $domain, 'SESSION_SECURE_COOKIE' => $secure, 'APP_URL' => rtrim($site, '/')]);
})->with([
    'same host' => ['https://site.gouv.bj/', 'https://site.gouv.bj', '', 'true'],
    'http' => ['http://site.test', 'http://site.test', '', 'false'],
    'subdomain' => ['https://creopse.com', 'https://admin.creopse.com', '.creopse.com', 'true'],
    'two level suffix' => ['https://www.site.co.uk', 'https://admin.site.co.uk', '.site.co.uk', 'true'],
    'two sites' => ['https://one.co.uk', 'https://two.co.uk', '', 'true'],
    'ip' => ['http://10.0.0.2:8000', 'http://10.0.0.2:4320', '', 'false'],
]);

it('accepts requests from the port of the site', function () {
    $this->postJson('/api/server/configure', ['appUrl' => 'http://localhost:8000', 'adminUrl' => 'http://localhost:4320'])->assertOk();

    expect(installerEnv()['SANCTUM_STATEFUL_DOMAINS'])->toBe('localhost,localhost:8000,localhost:4320');
});

it('creates no account when its role cannot be given', function () {
    Role::where('name', UserRole::SUPER_ADMIN->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->postJson('/api/install/create-admin', NEW_ADMIN)->assertServerError();

    expect(User::count())->toBe(0)->and(InstallationState::isPending())->toBeTrue();
});

it('does not end without an account', function () {
    config(['database.connections.mysql.database' => 'site']);

    $this->postJson('/api/install/finalize')->assertUnprocessable()->assertJsonPath('errorCode', 'installation/no_account');
    expect(File::exists(InstallationState::lockPath()))->toBeTrue();

    $this->postJson('/api/install/create-admin', NEW_ADMIN)->assertCreated();
    $this->postJson('/api/install/finalize')->assertOk();
    expect(File::exists(InstallationState::lockPath()))->toBeFalse()
        ->and(User::first()->hasRole(UserRole::SUPER_ADMIN->value))->toBeTrue();
});

it('tells why the database cannot be reached', function () {
    $this->postJson('/api/database/test', ['host' => '127.0.0.1', 'port' => 1, 'username' => 'x', 'password' => null, 'dbname' => 'site'])
        ->assertStatus(503)
        ->assertJsonPath('errorCode', 'database/unreachable');
});

it('says nothing about the server to the public', function () {
    config(['database.connections.testing' => ['driver' => 'sqlite', 'database' => '/nowhere/secret-name.sqlite', 'prefix' => '']]);
    DB::purge('testing');

    $response = $this->getJson('/api/database');
    config(['database.connections.testing.database' => ':memory:']);
    DB::purge('testing');

    expect($response->status())->toBe(503)->and($response->content())->not->toContain('secret-name');
})->skip(fn () => env('TEST_DB') === 'mysql', 'Written for SQLite');

describe('with a MySQL server', function () {
    beforeEach(function () {
        if (env('TEST_DB') !== 'mysql') {
            $this->markTestSkipped('Needs MySQL');
        }

        $server = config('database.connections.testing');
        $this->name = 'creopse_installer_test';
        $this->server = ['host' => $server['host'], 'port' => (int) $server['port'], 'username' => $server['username'], 'password' => $server['password'], 'dbname' => $this->name];
        $this->pdo = new PDO("mysql:host={$server['host']};port={$server['port']}", $server['username'], $server['password']);
        $this->pdo->exec("DROP DATABASE IF EXISTS `{$this->name}`");
    });

    afterEach(function () {
        if (isset($this->pdo)) {
            $this->pdo->exec("DROP DATABASE IF EXISTS `{$this->name}`");
        }
    });

    it('creates a database that does not exist', function () {
        $this->postJson('/api/database/test', $this->server)->assertOk()
            ->assertJsonPath('data.state', 'empty')->assertJsonPath('data.databaseExists', false);
        $this->postJson('/api/database/create', $this->server)->assertOk();

        expect(installerEnv())->toMatchArray(['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $this->name, 'DB_HOST' => $this->server['host']])
            ->and($this->pdo->query("SHOW DATABASES LIKE '{$this->name}'")->rowCount())->toBe(1);
    });

    it('saves the settings of a database that holds Creopse', function (array $rows, string $state) {
        $this->pdo->exec("CREATE DATABASE `{$this->name}`; CREATE TABLE `{$this->name}`.migrations (migration varchar(255)); INSERT INTO `{$this->name}`.migrations VALUES ('2024_03_01_233624_create_app_settings_table'); CREATE TABLE `{$this->name}`.users (id int)");

        foreach ($rows as $id) {
            $this->pdo->exec("INSERT INTO `{$this->name}`.users VALUES ({$id})");
        }

        $this->postJson('/api/database/test', $this->server)->assertOk()->assertJsonPath('data.state', $state);
        $this->postJson('/api/database/create', $this->server)->assertOk()->assertJsonPath('data.state', $state);
        expect(installerEnv()['DB_DATABASE'])->toBe($this->name);
    })->with([[[], 'started'], [[1], 'site']]);

    it('leaves the database of another application alone', function () {
        $this->pdo->exec("CREATE DATABASE `{$this->name}`; CREATE TABLE `{$this->name}`.wp_posts (id int)");

        $this->postJson('/api/database/test', $this->server)->assertOk()->assertJsonPath('data.state', 'other');
        $this->postJson('/api/database/create', $this->server)->assertConflict()->assertJsonPath('errorCode', 'database/not_empty');
        expect(installerEnv()['DB_DATABASE'])->toBe('before');
    });

    it('tells a wrong password from the rest', function () {
        $this->postJson('/api/database/test', [...$this->server, 'username' => 'nobody', 'password' => 'wrong'])
            ->assertStatus(503)->assertJsonPath('errorCode', 'database/access_denied');
    });
});
