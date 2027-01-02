<?php

use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\TrustedDevice;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserAuthenticator;
use Creopse\Creopse\Notifications\AuthenticatorNotification;
use Creopse\Creopse\Notifications\LoginCodeNotification;
use Creopse\Creopse\Services\Authenticators;
use Creopse\Creopse\Services\LoginCodes;
use Creopse\Creopse\Services\Totp;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use ParagonIE\ConstantTime\Base32;

beforeEach(function () {
    Notification::fake();
    $this->freezeTime();
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/']);

    $this->user = User::factory()->create(['email' => 'owner@example.com', 'password' => Hash::make('Right-password-1')]);
    $this->user->assignRole('super-admin');

    $this->code = fn (int $shift = 0) => Totp::at($this->secret, intdiv(now()->getTimestamp(), Totp::PERIOD) + $shift);
    // Turn the app on, then let 30 seconds pass: a code is taken once
    $this->add = function (): array {
        Sanctum::actingAs($this->user, ['*']);
        $this->secret = $this->postJson('/api/auth/authenticator/start', ['currentPassword' => 'Right-password-1'])->assertOk()->json('data.secret');
        $codes = $this->postJson('/api/auth/authenticator', ['code' => ($this->code)()])->assertCreated()->json('data.recoveryCodes');
        Auth::forgetGuards();
        $this->travel(Totp::PERIOD)->seconds();

        return $codes;
    };
    $this->password = function (): TestResponse {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['id' => 'owner@example.com', 'password' => 'Right-password-1', 'guard' => 'admin']);
    };
    $this->signIn = fn (string $code, array $values = []): TestResponse => $this->postJson('/api/auth/login/code', [
        'token' => ($this->password)()->assertForbidden()->json('data.token'), 'code' => $code, ...$values,
    ]);
});

it('gives the codes of the standard', function (int $time, string $code) {
    expect(Totp::at(Base32::encodeUpper('12345678901234567890'), intdiv($time, 30)))->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']]);

it('names the site and the account in the app', function () {
    expect(Totp::uri('ABC', 'Sunrise: Bakery & Co', 'jane@example.com'))
        ->toBe('otpauth://totp/Sunrise%20%20Bakery%20%26%20Co:jane%40example.com?secret=ABC&issuer=Sunrise%20%20Bakery%20%26%20Co');
});

it('asks for the code of the app in place of the e-mail, even when the e-mails are off', function (bool $byEmail) {
    LoginCodes::setEnabled($byEmail);
    ($this->add)();

    ($this->password)()->assertForbidden()->assertJson(['errorCode' => 'auth/code_required', 'data' => ['method' => 'app']])->assertJsonMissingPath('data.email');
    $this->assertGuest();

    ($this->signIn)(substr_replace(($this->code)(), ' ', 3, 0))->assertOk()->assertJsonPath('data.user.email', 'owner@example.com');
    expect(Auth::id())->toBe($this->user->id);
    Notification::assertNotSentTo($this->user, LoginCodeNotification::class);
})->with(['off' => false, 'on' => true]);

it('says that the code comes by e-mail to the others', function () {
    LoginCodes::setEnabled(true);
    ($this->password)()->assertForbidden()->assertJsonPath('data.method', 'email');
});

it('only turns on with the password, then a right code', function () {
    Sanctum::actingAs($this->user, ['*']);
    $this->postJson('/api/auth/authenticator', ['code' => '123456'])->assertForbidden()->assertJson(['errorCode' => 'auth/code_expired']);
    $this->postJson('/api/auth/authenticator/start', ['currentPassword' => 'nope'])->assertForbidden()->assertJson(['errorCode' => 'auth/wrong_password']);

    $this->secret = $this->postJson('/api/auth/authenticator/start', ['currentPassword' => 'Right-password-1'])->json('data.secret');
    $this->postJson('/api/auth/authenticator', ['code' => ($this->code)(5)])->assertForbidden()->assertJson(['errorCode' => 'auth/code_verification_failed']);
    $this->getJson('/api/auth/authenticator')->assertOk()->assertJsonPath('data.enabled', false);
    expect(UserAuthenticator::count())->toBe(0);

    $this->postJson('/api/auth/authenticator', ['code' => ($this->code)()])->assertCreated()->assertJsonCount(8, 'data.recoveryCodes');
    $this->getJson('/api/auth/authenticator')->assertJson(['data' => ['enabled' => true, 'recoveryCodesLeft' => 8]])->assertJsonMissingPath('data.secret');
    $this->postJson('/api/auth/authenticator/start', ['currentPassword' => 'Right-password-1'])->assertConflict();
    Notification::assertSentTo($this->user, AuthenticatorNotification::class, fn ($sent) => $sent->change === 'added');
});

it('keeps nothing that can be read in the database', function () {
    $codes = ($this->add)();
    $row = json_encode(DB::table('user_authenticators')->first());

    expect($row)->not->toContain($this->secret)->not->toContain($codes[0])->not->toContain(str_replace('-', '', $codes[0]));
});

it('ends what a weaker sign-in had opened', function () {
    LoginCodes::setEnabled(true);
    $token = ($this->password)()->json('data.token');
    $byEmail = Notification::sent($this->user, LoginCodeNotification::class)->last()->code;
    TrustedDevice::create(['user_id' => $this->user->id, 'token_hash' => 'x', 'name' => 'Old', 'expires_at' => now()->addDay()]);

    ($this->add)();

    expect(TrustedDevice::count())->toBe(0);
    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => $byEmail])->assertForbidden();
});

it('takes the codes of a clock that is a little off, each one once', function () {
    ($this->add)();
    $this->travel(5)->minutes();

    ($this->signIn)(($this->code)(-2))->assertForbidden();
    ($this->signIn)(($this->code)(-1))->assertOk();
    $code = ($this->code)(1);
    ($this->signIn)($code)->assertOk();
    ($this->signIn)($code)->assertForbidden()->assertJson(['errorCode' => 'auth/code_verification_failed']);
    // An older one neither
    ($this->signIn)(($this->code)())->assertForbidden();
});

it('takes each recovery code once, and tells it', function () {
    $codes = ($this->add)();

    ($this->signIn)(strtoupper(str_replace('-', ' ', $codes[2])))->assertOk();
    ($this->signIn)($codes[2])->assertForbidden();

    expect(Authenticators::of($this->user)->recovery_codes)->toHaveCount(7)
        ->and(LoginLog::orderBy('id')->pluck('event')->all())->toBe(['authenticator-added', 'recovery-code-used', 'login', 'code-failed']);
    Notification::assertSentTo($this->user, AuthenticatorNotification::class, fn ($sent) => $sent->change === 'recovery_used' && $sent->left === 7);
});

it('stops the guesses, and leaves the recovery codes to the owner', function () {
    $codes = ($this->add)();
    $wrong = ($this->code)(5);
    $token = ($this->password)()->json('data.token');

    for ($i = 0; $i < LoginCodes::MAX_ATTEMPTS; $i++) {
        $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => $wrong])->assertForbidden();
    }
    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => ($this->code)()])->assertJson(['errorCode' => 'auth/code_expired']);

    for ($i = LoginCodes::MAX_ATTEMPTS; $i < Authenticators::MAX_WRONG_PER_DAY; $i++) {
        ($this->signIn)($wrong)->assertForbidden();
    }
    ($this->signIn)(($this->code)())->assertTooManyRequests()->assertJson(['errorCode' => 'auth/too_many_codes']);
    ($this->signIn)($codes[0])->assertOk();
    ($this->signIn)(($this->code)())->assertOk();
});

it('skips the code on a remembered device', function () {
    ($this->add)();
    $cookie = ($this->signIn)(($this->code)(), ['rememberDevice' => true])->assertOk()->getCookie(LoginCodes::DEVICE_COOKIE);

    Auth::forgetGuards();
    $this->withCredentials()->withCookie(LoginCodes::DEVICE_COOKIE, $cookie->getValue());
    ($this->password)()->assertOk();
});

it('sends no e-mail for an account with an app', function () {
    LoginCodes::setEnabled(true);
    ($this->add)();
    $token = ($this->password)()->json('data.token');

    $this->postJson('/api/auth/login/code/resend', ['token' => $token])->assertForbidden();
    Notification::assertNotSentTo($this->user, LoginCodeNotification::class);
    expect(LoginCode::sole()->purpose)->toBe('app');
});

it('renews the recovery codes with the password', function () {
    $former = ($this->add)();
    Sanctum::actingAs($this->user, ['*']);
    $this->postJson('/api/auth/authenticator/recovery-codes', ['currentPassword' => 'nope'])->assertForbidden();
    $codes = $this->postJson('/api/auth/authenticator/recovery-codes', ['currentPassword' => 'Right-password-1'])->assertOk()->json('data.recoveryCodes');

    expect(array_intersect($former, $codes))->toBe([]);
    ($this->signIn)($former[0])->assertForbidden();
    ($this->signIn)($codes[0])->assertOk();
});

it('is removed with the password, or from the server', function () {
    ($this->add)();
    Sanctum::actingAs($this->user, ['*']);
    $this->postJson('/api/auth/authenticator/remove', ['currentPassword' => 'nope'])->assertForbidden();
    $this->postJson('/api/auth/authenticator/remove', ['currentPassword' => 'Right-password-1'])->assertOk();
    ($this->password)()->assertOk();
    Notification::assertSentTo($this->user, AuthenticatorNotification::class, fn ($sent) => $sent->change === 'removed');

    Auth::forgetGuards();
    ($this->add)();
    $this->artisan('creopse:remove-authenticator', ['account' => 'nobody'])->assertFailed();
    $this->artisan('creopse:remove-authenticator', ['account' => 'owner@example.com'])->assertSuccessful();
    ($this->password)()->assertOk();
});

it('lets nobody in when the secret cannot be read', function () {
    ($this->add)();
    DB::table('user_authenticators')->update(['secret' => 'from another APP_KEY']);

    ($this->signIn)(($this->code)())->assertForbidden()->assertJson(['errorCode' => 'auth/code_verification_failed']);
});

it('writes each e-mail in both languages', function (string $change, string $locale) {
    app()->setLocale($locale);
    $mail = (new AuthenticatorNotification($change, 3))->toMail($this->user);

    expect(implode(' ', [$mail->subject, ...$mail->introLines]))->not->toContain('creopse::')->not->toContain(':name')->not->toContain(':left');
})->with(['added', 'removed', 'recovery_used'])->with(['fr', 'en']);
