<?php

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserPasskey;
use Creopse\Creopse\Notifications\LoginCodeNotification;
use Creopse\Creopse\Notifications\PasskeyAddedNotification;
use Creopse\Creopse\Services\LoginCodes;
use Creopse\Creopse\Tests\Support\FakePasskeyDevice;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/']);

    $this->user = User::factory()->create(['email' => 'owner@example.com', 'password' => Hash::make('Right-password-1')]);
    $this->user->assignRole('super-admin');
    $this->device = new FakePasskeyDevice;

    $this->add = function (?User $user = null, ?FakePasskeyDevice $device = null, string $name = 'Phone'): TestResponse {
        Sanctum::actingAs($user ?? $this->user, ['*']);
        $asked = $this->postJson('/api/auth/passkeys/options', ['currentPassword' => 'Right-password-1'])->assertOk()->json('data');
        $added = $this->postJson('/api/auth/passkeys', ['token' => $asked['token'], 'name' => $name, 'credential' => ($device ?? $this->device)->create($asked['options'])]);
        Auth::forgetGuards();

        return $added;
    };
    $this->signIn = function (array $values = []): TestResponse {
        $asked = $this->postJson('/api/auth/passkeys/login/options')->assertOk()->json('data');

        return $this->postJson('/api/auth/passkeys/login', ['token' => $asked['token'], 'credential' => $this->device->get($asked['options']), 'guard' => 'admin', ...$values]);
    };
});

it('adds a passkey, then signs in with it', function () {
    ($this->add)()->assertCreated()->assertJsonPath('data.name', 'Phone')->assertJsonMissingPath('data.credential');
    Notification::assertSentTo($this->user, PasskeyAddedNotification::class);
    $this->assertGuest();

    ($this->signIn)()->assertOk()->assertJsonPath('data.user.email', 'owner@example.com');
    expect(Auth::id())->toBe($this->user->id)
        ->and(UserPasskey::sole()->last_used_at)->not->toBeNull()
        ->and(LoginLog::orderBy('id')->pluck('event')->all())->toBe(['passkey-added', 'login']);

    Auth::forgetGuards();
    ($this->signIn)()->assertOk();
});

it('does not ask for a code after a passkey: it already counts for two proofs', function () {
    LoginCodes::setEnabled(true);
    ($this->add)();
    ($this->signIn)()->assertOk();
    Notification::assertNotSentTo($this->user, LoginCodeNotification::class);
});

it('asks for the password before adding one', function () {
    Sanctum::actingAs($this->user, ['*']);
    $this->postJson('/api/auth/passkeys/options', ['currentPassword' => 'wrong'])->assertForbidden()->assertJsonPath('errorCode', 'auth/wrong_password');
    $this->postJson('/api/auth/passkeys/options')->assertStatus(422);
    Auth::forgetGuards();
    $this->postJson('/api/auth/passkeys/options', ['currentPassword' => 'Right-password-1'])->assertUnauthorized();
});

it('refuses an answer that is not the right one', function (Closure $cheat) {
    ($this->add)();
    $cheat($this->device);
    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_refused');
    $this->assertGuest();
})->with([
    'made on another site' => fn ($device) => $device->origin = 'https://evil.example',
    'the person was not checked' => fn ($device) => $device->checksThePerson = false,
    'a copy of the key' => fn ($device) => $device->counter = 1,
]);

it('refuses another key that says it is the same one', function () {
    ($this->add)();
    $this->device = $this->device->forged();
    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_refused');
});

it('takes each answer once, and not too late', function () {
    ($this->add)();
    $asked = $this->postJson('/api/auth/passkeys/login/options')->json('data');
    $answer = ['token' => $asked['token'], 'credential' => $this->device->get($asked['options']), 'guard' => 'admin'];
    $this->postJson('/api/auth/passkeys/login', $answer)->assertOk();
    $this->postJson('/api/auth/passkeys/login', $answer)->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_expired');

    $asked = $this->postJson('/api/auth/passkeys/login/options')->json('data');
    $this->travel(6)->minutes();
    $this->postJson('/api/auth/passkeys/login', ['token' => $asked['token'], 'credential' => $this->device->get($asked['options'])])
        ->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_expired');
});

it('does not add a passkey with what another account was asked', function () {
    Sanctum::actingAs($this->user, ['*']);
    $asked = $this->postJson('/api/auth/passkeys/options', ['currentPassword' => 'Right-password-1'])->json('data');
    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->postJson('/api/auth/passkeys', ['token' => $asked['token'], 'credential' => $this->device->create($asked['options'])])
        ->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_expired');
    expect(UserPasskey::count())->toBe(0);
});

it('does not add the same one twice, nor what is not a passkey', function () {
    ($this->add)()->assertCreated();
    ($this->add)()->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_refused');

    $asked = $this->postJson('/api/auth/passkeys/login/options')->json('data');
    foreach (['nothing', '{}', '[]', '{"id":"YQ","rawId":"YQ","type":"public-key","response":{}}'] as $credential) {
        $this->postJson('/api/auth/passkeys/login', ['token' => $asked['token'], 'credential' => $credential])->assertForbidden();
        $asked = $this->postJson('/api/auth/passkeys/login/options')->json('data');
    }
});

it('keeps out the accounts that may not sign in', function () {
    ($this->add)();
    $this->user->update(['account_status' => AccountStatus::DISABLED->value]);
    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/user_disabled');

    $this->user->update(['account_status' => AccountStatus::ENABLED->value]);
    $this->user->syncRoles(['user']);
    $this->user->forceFill(['profile_type' => 'visitor'])->save();
    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/no_admin_access');

    $this->user->delete();
    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_unknown');
    $this->assertGuest();
});

it('only manages the passkeys of the account', function () {
    $id = ($this->add)()->json('data.id');

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->getJson('/api/auth/passkeys')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson("/api/auth/passkeys/{$id}", ['name' => 'Mine'])->assertNotFound();
    $this->deleteJson("/api/auth/passkeys/{$id}");
    expect(UserPasskey::sole()->name)->toBe('Phone');

    Sanctum::actingAs($this->user, ['*']);
    $this->putJson("/api/auth/passkeys/{$id}", ['name' => 'Work phone'])->assertOk();
    $this->getJson('/api/auth/passkeys')->assertJsonPath('data.0.name', 'Work phone')->assertJsonMissingPath('data.0.credential');
    $this->deleteJson("/api/auth/passkeys/{$id}")->assertOk();
    Auth::forgetGuards();

    ($this->signIn)()->assertForbidden()->assertJsonPath('errorCode', 'auth/passkey_unknown');
});

it('tells nothing of the accounts, and names the site', function () {
    ($this->add)();
    $options = json_decode($this->postJson('/api/auth/passkeys/login/options')->json('data.options'), true);
    expect($options)->toMatchArray(['rpId' => 'localhost', 'userVerification' => 'required'])
        ->and($options['allowCredentials'] ?? [])->toBe([]);

    config(['creopse.passkeys.domain' => 'example.com']);
    expect(json_decode($this->postJson('/api/auth/passkeys/login/options')->json('data.options'), true)['rpId'])->toBe('example.com');
});
