<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Helpers\EnvFile;
use Creopse\Creopse\Helpers\InstallationState;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\MailSettings;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

const MAIL_FORM = [
    'host' => 'smtp.example.com', 'port' => 587, 'username' => 'site@example.com', 'password' => 'p$1 "x',
    'fromAddress' => 'site@example.com', 'fromName' => 'Mon site',
];

beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/creopse-mail-'.uniqid();
    mkdir($this->folder);
    app()->useEnvironmentPath($this->folder);
    file_put_contents(EnvFile::path(), "MAIL_MAILER=log\n");
});

afterEach(function () {
    File::deleteDirectory($this->folder);
    File::delete(InstallationState::lockPath());
});

function mailManager(): User
{
    $user = User::factory()->create(['password' => Hash::make('motdepasse1')]);
    $user->givePermissionTo(PermissionList::MANAGE_APP_SETTINGS->value);
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function writtenMail(): array
{
    return Dotenv::parse(file_get_contents(EnvFile::path()));
}

function savedMail(array $values = []): void
{
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => [
        'transport' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587, 'username' => 'site@example.com', 'password' => 'saved', ...$values,
    ]]);
}

it('knows when the e-mails go nowhere', function (string $mailer, bool $configured) {
    config(['mail.default' => $mailer, 'mail.mailers.failover' => ['transport' => 'failover', 'mailers' => ['smtp', 'log']]]);

    expect(MailSettings::configured())->toBe($configured);
})->with([['log', false], ['array', false], ['smtp', true], ['failover', true], ['unknown', false]]);

it('never gives the password back', function () {
    mailManager();
    savedMail();

    $response = $this->getJson('/api/mail-settings')->assertOk()
        ->assertJsonPath('data.hasPassword', true)->assertJsonPath('data.host', 'smtp.example.com');
    expect($response->content())->not->toContain('"saved"');
});

it('saves the settings of someone who gives their password', function () {
    mailManager();

    $this->putJson('/api/mail-settings', [...MAIL_FORM, 'currentPassword' => 'wrong'])
        ->assertForbidden()->assertJsonPath('errorCode', 'auth/wrong_password');
    expect(writtenMail()['MAIL_MAILER'])->toBe('log');

    $this->putJson('/api/mail-settings', [...MAIL_FORM, 'currentPassword' => 'motdepasse1'])->assertOk();
    expect(writtenMail())->toMatchArray([
        'MAIL_MAILER' => 'smtp', 'MAIL_HOST' => 'smtp.example.com', 'MAIL_PORT' => '587',
        'MAIL_PASSWORD' => 'p$1 "x', 'MAIL_FROM_NAME' => 'Mon site', 'MAIL_REPLY_TO_ADDRESS' => 'site@example.com',
    ]);
});

it('keeps the saved password for the same server only', function (array $changes, string $password) {
    mailManager();
    savedMail();

    $this->putJson('/api/mail-settings', [...MAIL_FORM, 'password' => '', 'currentPassword' => 'motdepasse1', ...$changes])->assertOk();
    expect(writtenMail()['MAIL_PASSWORD'])->toBe($password);
})->with([[[], 'saved'], [['host' => 'elsewhere.example.com'], ''], [['port' => 2525], ''], [['username' => 'other'], '']]);

it('refuses those who do not manage the settings', function () {
    $this->getJson('/api/mail-settings')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->getJson('/api/mail-settings')->assertForbidden();
    $this->putJson('/api/mail-settings', MAIL_FORM)->assertForbidden();
    $this->postJson('/api/mail-settings/test', MAIL_FORM)->assertForbidden();
});

it('tells that the mail server cannot be reached, and saves nothing', function () {
    mailManager();

    $this->postJson('/api/mail-settings/test', [...MAIL_FORM, 'host' => '127.0.0.1', 'port' => 1, 'to' => 'me@example.com'])
        ->assertStatus(503)->assertJsonPath('errorCode', 'mail/unreachable');
    expect(writtenMail())->toBe(['MAIL_MAILER' => 'log']);
});

it('is open to the installer, and closed after it', function () {
    File::ensureDirectoryExists(dirname(InstallationState::lockPath()));
    File::put(InstallationState::lockPath(), '');

    $this->postJson('/api/install/mail', MAIL_FORM)->assertOk();
    expect(writtenMail()['MAIL_HOST'])->toBe('smtp.example.com');

    User::factory()->create();
    $this->postJson('/api/install/mail', MAIL_FORM)->assertForbidden();
    $this->postJson('/api/install/mail/test', MAIL_FORM)->assertForbidden();
});
