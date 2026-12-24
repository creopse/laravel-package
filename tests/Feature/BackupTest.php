<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Backups\BackupException;
use Creopse\Creopse\Services\Backups\Backups;
use Creopse\Creopse\Services\Backups\DatabaseDump;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['app.name' => 'Mon Site']);
    Storage::fake('local');
    Storage::fake('public');
    // Storage::fake() leaves the driver out of the configuration
    config(['filesystems.disks.local.driver' => 'local', 'filesystems.disks.public.driver' => 'local']);
    File::deleteDirectory(storage_path('app/creopse-backups'));
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/creopse-backups'));
    DB::statement('drop view if exists known_users');
    Schema::dropIfExists('added_since');

    if (app()->isDownForMaintenance()) {
        $this->artisan('up');
    }

    // On MySQL, creating a table ends the transaction that undoes the test
    if (DB::getDriverName() === 'mysql') {
        RefreshDatabaseState::$migrated = false;
    }
});

function backups(): Backups
{
    return app(Backups::class);
}

function backupManager(PermissionList ...$permissions): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_column($permissions ?: [PermissionList::MANAGE_BACKUPS], 'value'));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function zipOf(string $name): ZipArchive
{
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path("backups/{$name}"));

    return $zip;
}

/** The rows of each table, without what the backup leaves out */
function everything(): array
{
    return collect(Schema::getTables())
        ->when(DB::getDriverName() === 'mysql', fn ($tables) => $tables->where('schema', DB::getDatabaseName()))
        ->pluck('name')
        ->reject(fn ($table) => in_array($table, ['cache', 'cache_locks', 'sessions', 'jobs', 'migrations'], true))
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->map(fn ($row) => json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE))->sort()->values()->all()])
        ->all();
}

it('keeps the database and the media in one file', function () {
    Storage::disk('public')->put('images/été 1.jpg', 'picture');
    Storage::disk('public')->put('.htaccess', 'rules');

    $name = backups()->create();
    $zip = zipOf($name);

    expect($name)->toStartWith('mon-site_')->toContain('_full_manual_')
        ->and($zip->getFromName('media/images/été 1.jpg'))->toBe('picture')
        ->and($zip->locateName('media/.htaccess'))->toBeFalse()
        ->and($zip->getFromName('database.sql'))->toContain('INSERT INTO')->toEndWith("-- End\n")
        ->and(File::files(storage_path('app/creopse-backups')))->toHaveCount(2)
        ->and(backups()->state()['status'])->toBe('done')
        ->and(backups()->all()->first())->toMatchArray(['name' => $name, 'media' => true, 'origin' => 'manual']);
});

it('puts back exactly what it saved', function () {
    $mark = "-- end;\n-- Creopse\n";
    $user = User::factory()->create(['firstname' => "L'été \"à\" \\ 😀 ? :name\r\n{$mark}"]);
    NewsArticle::create(['title' => '{"en":"Kept"}', 'content' => '{"en":"'.str_repeat('Long text; ', 5000).'"}', 'status' => 3]);
    User::factory()->count(450)->create();
    Storage::disk('public')->put('images/a.jpg', 'before');

    DB::statement('create view known_users as select id from users');

    $before = everything();
    $name = backups()->create();

    NewsArticle::query()->forceDelete();
    $user->forceFill(['firstname' => 'Changed'])->save();
    Schema::create('added_since', fn ($table) => $table->id());
    Storage::disk('public')->put('images/a.jpg', 'after');
    Storage::disk('public')->put('images/new.jpg', 'new');

    $this->artisan('creopse:restore', ['backup' => $name, '--force' => true])
        ->expectsOutputToContain('The backup is restored')
        ->assertSuccessful();

    expect(everything())->toBe($before)
        ->and(DB::table('known_users')->count())->toBe(User::withTrashed()->count())
        ->and(Schema::hasTable('added_since'))->toBeFalse()
        ->and(Storage::disk('public')->get('images/a.jpg'))->toBe('before')
        ->and(Storage::disk('public')->get('images/new.jpg'))->toBe('new')
        ->and(app()->isDownForMaintenance())->toBeFalse()
        // The state just before can itself be put back
        ->and(backups()->all()->firstWhere('origin', 'restore'))->not->toBeNull();
});

it('puts back an SQLite database whose tables refer to each other', function () {
    $file = tempnam(sys_get_temp_dir(), 'creopse');
    $default = DB::getDefaultConnection();
    // Of its own: the one of the tests is in a transaction, where SQLite behaves differently
    config(['database.connections.site' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::setDefaultConnection('site');

    try {
        foreach (['parents' => 'children', 'children' => 'parents'] as $name => $other) {
            Schema::create($name, function ($table) use ($other) {
                $table->id();
                $table->foreignId('other_id')->nullable()->constrained($other);
            });
        }
        DB::table('parents')->insert(['id' => 1]);
        DB::table('children')->insert(['id' => 1, 'other_id' => 1]);
        DB::table('parents')->update(['other_id' => 1]);

        app(DatabaseDump::class)->write("{$file}.sql", fn () => null);
        app(DatabaseDump::class)->restore("{$file}.sql");

        expect(DB::table('parents')->value('other_id'))->toBe(1)
            ->and(DB::table('children')->value('other_id'))->toBe(1)
            ->and(DB::scalar('PRAGMA foreign_keys'))->toBe(1);
    } finally {
        DB::purge('site');
        DB::setDefaultConnection($default);
        @unlink($file);
        @unlink("{$file}.sql");
    }
});

it('keeps the texts that are not UTF-8', function () {
    Schema::create('added_since', function ($table) {
        $table->id();
        $table->binary('data')->nullable();
        $table->double('number')->nullable();
        $table->decimal('price', 20, 4)->nullable();
    });
    DB::table('added_since')->insert(['data' => "\x00\xff\xfe'\n", 'number' => 0.1 + 0.2, 'price' => '1234567890123.4567']);
    DB::table('added_since')->insert(['data' => '', 'number' => 1e-9, 'price' => null]);
    $before = DB::table('added_since')->get()->toArray();

    $file = storage_path('app/creopse-test.sql');
    app(DatabaseDump::class)->write($file, fn () => null);
    DB::table('added_since')->delete();
    app(DatabaseDump::class)->restore($file);
    File::delete($file);

    expect(DB::table('added_since')->get()->toArray())->toEqual($before);
});

it('changes nothing when the backup is damaged or is something else', function () {
    $name = backups()->create(false);
    $count = User::count();

    $zip = zipOf($name);
    $zip->addFromString('database.sql', substr($zip->getFromName('database.sql'), 0, -500));
    $zip->close();

    $this->artisan('creopse:restore', ['backup' => $name, '--force' => true])->expectsOutputToContain('damaged')->assertFailed();
    $this->artisan('creopse:restore', ['backup' => __FILE__, '--force' => true])->expectsOutputToContain('is not a backup')->assertFailed();

    expect(User::count())->toBe($count)->and(app()->isDownForMaintenance())->toBeFalse();
});

it('asks before it restores', function () {
    $name = backups()->create(false);
    User::factory()->create(['username' => 'since']);

    $this->artisan('creopse:restore', ['backup' => $name])
        ->expectsConfirmation('Restore this backup?', 'no')
        ->assertFailed();

    expect(User::where('username', 'since')->exists())->toBeTrue();
});

it('is made after the answer, and followed by the screen', function () {
    backupManager();

    $this->postJson('/api/backups', ['media' => false])->assertAccepted()->assertJsonPath('data.status', 'running');

    $data = $this->getJson('/api/backups')->assertOk()->json('data');

    expect($data['state'])->toMatchArray(['status' => 'done', 'media' => false])
        ->and($data['items'])->toHaveCount(1)
        ->and($data['items'][0]['name'])->toBe($data['state']['name'])
        ->and($data['settings'])->toBe(['frequency' => 'off', 'keep' => 7, 'media' => true]);
});

it('makes one backup at a time', function () {
    backupManager();
    backups()->start(true);

    $this->postJson('/api/backups')->assertConflict();

    // Killed by the server: nothing holds the lock any more
    $this->travel(1)->minutes();
    expect($this->getJson('/api/backups')->json('data.state.error'))->toBe('interrupted');
    $this->postJson('/api/backups')->assertAccepted();
});

it('does not start while another process makes one', function () {
    File::ensureDirectoryExists(storage_path('app/creopse-backups'));
    $lock = fopen(storage_path('app/creopse-backups/lock'), 'c');
    flock($lock, LOCK_EX);

    try {
        expect(fn () => backups()->create())->toThrow(BackupException::class, 'already');
    } finally {
        fclose($lock);
    }
});

it('gives a link of a few minutes to download a backup', function () {
    backupManager();
    $name = backups()->create(false);
    $path = $this->postJson("/api/backups/{$name}/link")->assertOk()->json('data.path');

    app('auth')->forgetGuards();
    $this->get("/api/backups/{$name}/download")->assertForbidden();
    expect($this->get($path)->assertOk()->streamedContent())->toBe(Storage::disk('local')->get("backups/{$name}"));

    $this->travel(3)->minutes();
    $this->get($path)->assertForbidden();
});

it('needs its own permission', function () {
    $name = backups()->create(false);
    backupManager(PermissionList::MANAGE_APP_SETTINGS);

    $this->getJson('/api/backups')->assertForbidden();
    $this->postJson('/api/backups')->assertForbidden();
    $this->postJson("/api/backups/{$name}/link")->assertForbidden();
    $this->deleteJson("/api/backups/{$name}")->assertForbidden();
    $this->putJson('/api/backups/settings', ['frequency' => 'daily', 'keep' => 1, 'media' => true])->assertForbidden();

    // Nor from the settings of the panel
    $this->putJson('/api/app-settings', ['backupFrequency' => 'daily'])->assertOk();
    expect(AppSetting::where('key', 'backupFrequency')->exists())->toBeFalse()
        ->and(User::factory()->create()->assignRole('super-admin')->can('manage-backups'))->toBeTrue()
        ->and(User::factory()->create()->assignRole('admin')->can('manage-backups'))->toBeFalse();
});

it('deletes a backup, and nothing else', function () {
    backupManager();
    $name = backups()->create(false);
    Storage::disk('local')->put('backups/other.zip', 'other');

    $this->deleteJson('/api/backups/other.zip')->assertNotFound();
    $this->deleteJson("/api/backups/{$name}")->assertOk();
    $this->deleteJson("/api/backups/{$name}")->assertNotFound();

    expect(Storage::disk('local')->allFiles('backups'))->toBe(['backups/other.zip']);
});

it('makes the automatic backups when they are due, and keeps the last ones', function () {
    $this->travelTo('2026-12-22 04:00:00');
    $this->artisan('creopse:backup --scheduled')->assertSuccessful();
    expect(backups()->all())->toBeEmpty()->and(backups()->schedulerRuns())->toBeTrue();

    backups()->create(false);
    backups()->saveSettings('daily', 2, false);

    foreach (range(1, 4) as $day) {
        $this->artisan('creopse:backup --scheduled')->assertSuccessful();
        $this->travel(15)->minutes();
        $this->artisan('creopse:backup --scheduled')->assertSuccessful();
        $this->travelTo("2026-12-2{$day} 23:50:00");
        $this->travelTo(now()->setDay(22 + $day)->setTime(2, 50));
        $this->artisan('creopse:backup --scheduled')->assertSuccessful();
        $this->travelTo(now()->setTime(3, 5));
    }

    $all = backups()->all();
    expect($all->where('origin', 'auto')->map(fn ($backup) => $backup['created_at']->toDateString())->values()->all())
        ->toBe(['2026-12-25', '2026-12-24'])
        ->and($all->where('origin', 'manual'))->toHaveCount(1);
});

it('waits a week or a month between two automatic backups', function (string $frequency, string $before, string $after) {
    $this->travelTo('2026-01-31 04:00:00');
    backups()->saveSettings($frequency, 7, false);
    $this->artisan('creopse:backup --scheduled');

    $this->travelTo("{$before} 04:00:00");
    expect(backups()->isDue())->toBeFalse();
    $this->travelTo("{$after} 04:00:00");
    expect(backups()->isDue())->toBeTrue();
})->with([['weekly', '2026-02-06', '2026-02-07'], ['monthly', '2026-02-27', '2026-02-28']]);

it('tries an automatic backup that fails once a day', function () {
    $this->travelTo('2026-12-22 04:00:00');
    backups()->saveSettings('daily', 7, true);
    config(['creopse.backups.disk' => 'public']);

    $this->artisan('creopse:backup --scheduled')->assertFailed();
    expect(backups()->isDue())->toBeFalse()->and(backups()->state()['error'])->toBe('public_disk');

    $this->travel(1)->days();
    expect(backups()->isDue())->toBeTrue();
});
