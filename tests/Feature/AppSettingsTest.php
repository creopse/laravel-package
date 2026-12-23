<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Mail\BugReport;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

function signInWith(PermissionList ...$permissions): void
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions));

    Sanctum::actingAs($user, ['*']);
}

function appSetting(string $key): ?string
{
    return AppSetting::where('key', $key)->value('value');
}

function setAppSetting(string $key, string $value): void
{
    AppSetting::updateOrCreate(['key' => $key], ['value' => $value]);
}

it('saves the settings of the panel and those of a plugin', function () {
    signInWith(PermissionList::MANAGE_APP_SETTINGS);

    $this->putJson('/api/app-settings', [
        'basePath' => 'manage',
        'allowSiteRegistration' => '1',
        'adminProfileTypeLabel' => '',
        'appearance.colors.primary' => '#1e9cd7',
        'appearance.authPages.backgroundColor.dark' => 'rgba(0, 0, 0, 0.5)',
        'appearance.authPages.brand.size' => '80',
        'shop.currency' => 'XOF',
    ])->assertOk();

    expect(appSetting('basePath'))->toBe('manage')
        ->and(appSetting('appearance.authPages.backgroundColor.dark'))->toBe('rgba(0, 0, 0, 0.5)')
        ->and(appSetting('shop.currency'))->toBe('XOF');
});

it('refuses a value that a setting cannot have, and saves nothing', function (string $key, mixed $value) {
    signInWith(PermissionList::MANAGE_APP_SETTINGS);
    $before = appSetting('allowSiteRegistration');

    $errors = $this->putJson('/api/app-settings', ['allowSiteRegistration' => $before === '1' ? '0' : '1', $key => $value])
        ->assertStatus(422)->assertJsonPath('errorCode', 'form/invalid_data')->json('data');

    expect(array_keys($errors))->toBe([$key])
        ->and(appSetting('allowSiteRegistration'))->toBe($before);
})->with([
    'a yes or no' => ['allowAdminRegistration', 'maybe'],
    'a color' => ['appearance.colors.primary', 'red;}body{display:none'],
    'a size' => ['appearance.authPages.brand.size', '9000'],
    'a choice' => ['content.iconPicker.valueType', 'png'],
    'a path' => ['basePath', 'a/b'],
    'a list' => ['shop.currency', ['XOF']],
]);

it('refuses the address of something else for the panel', function (string $path) {
    signInWith(PermissionList::MANAGE_APP_SETTINGS);
    Route::get('/services/{id}', fn () => 'page');

    $this->putJson('/api/app-settings', ['basePath' => $path])->assertStatus(422)->assertJsonStructure(['data' => ['basePath']]);
})->with(['api', 'storage', 'services', 'Services', 'editor-page']);

it('accepts the address the panel already has', function () {
    signInWith(PermissionList::MANAGE_APP_SETTINGS);
    setAppSetting('basePath', 'services');
    Route::get('/services', fn () => 'page');

    $this->putJson('/api/app-settings', ['basePath' => 'services'])->assertOk();
    $this->putJson('/api/app-settings', ['basePath' => 'creopse'])->assertOk();
});

it('translates with Google, for who writes the texts', function () {
    signInWith(PermissionList::MANAGE_CONTENT);
    setAppSetting('translation.googleTranslate.apiKey', 'g-key');
    Http::fake(['translation.googleapis.com/*' => Http::response(['data' => ['translations' => [['translatedText' => 'Hello']]]])]);

    $this->postJson('/api/translate', ['text' => 'Bonjour', 'target' => 'en'])->assertOk()->assertJsonPath('data.text', 'Hello');

    // The key is not in the address, which is written in the logs
    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'g-key')
        && $request->hasHeader('X-Goog-Api-Key', 'g-key') && $request['format'] === 'text');
});

it('translates with DeepL, at the address of the plan', function (string $key, string $host) {
    signInWith(PermissionList::EDIT_ARTICLE);
    setAppSetting('translation.deeplTranslate.apiKey', $key);
    Http::fake(['*' => Http::response(['translations' => [['text' => '<p>Hello</p>']]])]);

    $this->postJson('/api/translate', ['text' => '<p>Bonjour</p>', 'target' => 'en'])
        ->assertOk()->assertJsonPath('data.text', '<p>Hello</p>');

    Http::assertSent(fn (Request $request) => $request->url() === "https://{$host}/v2/translate"
        && $request->hasHeader('Authorization', "DeepL-Auth-Key {$key}") && $request['tag_handling'] === 'html');
})->with([['free:fx', 'api-free.deepl.com'], ['paid', 'api.deepl.com']]);

it('says why a text is not translated', function (int $status, array $body, string $code) {
    signInWith(PermissionList::MANAGE_CONTENT);
    setAppSetting('translation.googleTranslate.apiKey', 'g-key');
    Http::fake(['*' => Http::response($body, $status)]);

    $this->postJson('/api/translate', ['text' => 'Bonjour', 'target' => 'en'])
        ->assertStatus(503)->assertJsonPath('errorCode', $code);
})->with([
    [403, [], 'translation/key_refused'],
    [400, ['error' => ['details' => [['reason' => 'API_KEY_INVALID']]]], 'translation/key_refused'],
    [429, [], 'translation/quota'],
    [500, [], 'translation/failed'],
    [200, [], 'translation/failed'],
]);

it('translates nothing without a key, nor for an account that writes no text', function () {
    Http::fake();
    signInWith(PermissionList::MANAGE_CONTENT);
    $this->postJson('/api/translate', ['text' => 'Bonjour', 'target' => 'en'])
        ->assertStatus(503)->assertJsonPath('errorCode', 'translation/not_configured');

    signInWith(PermissionList::VIEW_ABOUT);
    $this->postJson('/api/translate', ['text' => 'Bonjour', 'target' => 'en'])->assertForbidden();
    Http::assertNothingSent();
});

it('sends a bug report to the address of the configuration only', function () {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.test', 'creopse.bug_report_email' => 'bugs@site.test']);
    signInWith(PermissionList::VIEW_ABOUT);

    $this->getJson('/api/bug-reports')->assertOk()->assertJsonPath('data.available', true);
    $this->postJson('/api/bug-reports', [
        'content' => '<p>It <b>breaks</b></p><script>alert(1)</script>', 'version' => '0.10.0', 'recipients' => ['other@site.test'],
    ])->assertOk();

    Mail::assertSent(BugReport::class, 1);
    Mail::assertSent(BugReport::class, fn (BugReport $mail) => $mail->hasTo('bugs@site.test') && ! $mail->hasTo('other@site.test')
        && str_contains($mail->render(), '<b>breaks</b>') && str_contains($mail->render(), 'Panel: 0.10.0')
        && ! str_contains($mail->render(), '<script'));
});

it('does not pretend that a bug report left', function () {
    Mail::fake();
    config(['mail.default' => 'log']);
    signInWith(PermissionList::VIEW_ABOUT);

    $this->getJson('/api/bug-reports')->assertOk()->assertJsonPath('data.available', false);
    $this->postJson('/api/bug-reports', ['content' => 'It breaks'])
        ->assertStatus(503)->assertJsonPath('errorCode', 'mail/not_configured');
    Mail::assertNothingSent();

    signInWith(PermissionList::VIEW_NOTIFICATIONS);
    $this->postJson('/api/bug-reports', ['content' => 'It breaks'])->assertForbidden();
});
