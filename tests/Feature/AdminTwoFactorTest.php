<?php

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Http\Controllers\Auth\ProviderController;
use Creopse\Creopse\Models\AdminProfile;
use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\TrustedDevice;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\LoginCodeNotification;
use Creopse\Creopse\Services\LoginCodes;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

const SECRET = 'Secret-password-1';

function manager(string $role = 'super-admin', array $values = []): User
{
    $user = User::factory()->create(['email' => 'manager@example.com', 'password' => Hash::make(SECRET), ...$values]);
    $user->assignRole($role);

    return $user;
}

function signIn($test, array $values = [])
{
    Auth::forgetGuards();

    return $test->postJson('/api/auth/login', ['id' => 'manager@example.com', 'password' => SECRET, 'guard' => 'admin', ...$values]);
}

function lastCode(User $user): string
{
    return Notification::sent($user, LoginCodeNotification::class)->last()->code;
}

function wrongCode(User $user): string
{
    return lastCode($user) === '000000' ? '000001' : '000000';
}

beforeEach(function () {
    Notification::fake();
    // The limits of the routes are not what is tested here
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->enabledAtFirst = LoginCodes::enabled();
    LoginCodes::setEnabled(true);
});

it('signs in without a code while the setting is off', function () {
    LoginCodes::setEnabled(false);
    manager();

    signIn($this)->assertOk()->assertJsonPath('data.user.email', 'manager@example.com');
    Notification::assertNothingSent();
});

it('is off after an update', function () {
    expect($this->enabledAtFirst)->toBeFalse();
});

it('asks for the code, then signs in', function () {
    $user = manager();

    $asked = signIn($this)->assertForbidden()->assertJson(['errorCode' => 'auth/code_required']);
    expect(Auth::guard('admin')->check())->toBeFalse()
        ->and($asked->json('data.email'))->toBe('m******@example.com')
        ->and($asked->json('data.user'))->toBeNull()
        ->and(LoginCode::sole()->code_hash)->not->toContain(lastCode($user));

    $code = lastCode($user);
    $this->postJson('/api/auth/login/code', ['token' => $asked->json('data.token'), 'code' => substr($code, 0, 3).' '.substr($code, 3)])
        ->assertOk()->assertJsonPath('data.user.id', $user->id);

    expect(Auth::guard('admin')->id())->toBe($user->id)
        ->and(LoginLog::orderBy('id')->pluck('event')->all())->toBe(['code-sent', 'login']);

    // Only once
    $this->postJson('/api/auth/login/code', ['token' => $asked->json('data.token'), 'code' => $code])
        ->assertForbidden()->assertJson(['errorCode' => 'auth/code_expired']);
});

it('sends nothing for a wrong password', function () {
    manager();

    signIn($this, ['password' => 'nope'])->assertJson(['errorCode' => 'auth/invalid_credentials']);
    Notification::assertNothingSent();
});

it('asks for the code from the site and from a mobile application too', function (array $values) {
    manager();

    $response = signIn($this, $values)->assertForbidden()->assertJson(['errorCode' => 'auth/code_required']);

    expect($response->json('data'))->toHaveKeys(['token', 'email'])->not->toHaveKey('user')
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
})->with([
    'the mobile application' => [['device_name' => 'Phone', 'device_id' => 'x1']],
    'another guard' => [['guard' => 'web']],
]);

it('gives a mobile application its token after the code', function () {
    $user = manager();
    $token = signIn($this, ['device_name' => 'Phone'])->json('data.token');

    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user), 'device_name' => 'Phone'])
        ->assertOk()->assertJsonStructure(['data' => ['token', 'user']]);
});

it('asks for the code after a sign-in with Google, Apple or a phone', function () {
    $user = manager();
    $controller = new class extends ProviderController {};
    $login = new ReflectionMethod(ProviderController::class, 'loginUser');

    Route::post('/api/provider-test', fn (Request $request) => $login->invoke($controller, $request, $user, false));

    $this->postJson('/api/provider-test')->assertForbidden()->assertJson(['errorCode' => 'auth/code_required']);
    expect(Auth::check())->toBeFalse();
});

it('asks nothing to the members of the site', function () {
    $user = manager(UserRole::USER->value);

    expect($user->hasAdminAccess())->toBeFalse();
    signIn($this, ['guard' => 'web'])->assertOk();
    Notification::assertNothingSent();
    expect(LoginLog::count())->toBe(0);
});

it('knows an account that manages the site by its profile or one permission', function () {
    $byProfile = User::factory()->create();
    $byProfile->forceFill(['profile_type' => ProfileType::ADMIN->value, 'profile_id' => AdminProfile::create([])->id])->save();
    $byPermission = manager(UserRole::USER->value);
    $byPermission->givePermissionTo('manage-news');

    expect($byProfile->fresh()->hasAdminAccess())->toBeTrue()
        ->and($byPermission->fresh()->hasAdminAccess())->toBeTrue();
});

it('refuses the right code after five wrong ones', function () {
    $user = manager();
    $token = signIn($this)->json('data.token');

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => wrongCode($user)])
            ->assertForbidden()->assertJson(['errorCode' => 'auth/code_verification_failed']);
    }

    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user)])
        ->assertForbidden()->assertJson(['errorCode' => 'auth/code_expired']);
    expect(LoginLog::where('event', 'code-failed')->count())->toBe(5);
});

it('refuses a code after fifteen minutes', function () {
    $user = manager();
    $token = signIn($this)->json('data.token');
    $this->travel(16)->minutes();

    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user)])->assertJson(['errorCode' => 'auth/code_expired']);
    $this->postJson('/api/auth/login/code/resend', ['token' => $token])->assertJson(['errorCode' => 'auth/code_expired']);
});

it('refuses an account disabled in between', function () {
    $user = manager();
    $token = signIn($this)->json('data.token');
    $user->update(['account_status' => AccountStatus::DISABLED->value]);

    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user)])->assertJson(['errorCode' => 'auth/user_disabled']);
    expect(Auth::guard('admin')->check())->toBeFalse();
});

it('sends another code after a minute, which replaces the first', function () {
    $user = manager();
    $token = signIn($this)->json('data.token');
    $first = lastCode($user);

    $this->postJson('/api/auth/login/code/resend', ['token' => $token])->assertStatus(429)->assertJson(['errorCode' => 'auth/too_many_codes']);
    $this->travel(61)->seconds();

    // One time in a million the two codes are the same
    do {
        $this->postJson('/api/auth/login/code/resend', ['token' => $token])->assertOk();
        $this->travel(61)->seconds();
    } while (lastCode($user) === $first);

    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => $first])->assertJson(['errorCode' => 'auth/code_verification_failed']);
    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user)])->assertOk();
});

it('sends at most ten codes an hour to an account', function () {
    manager();

    foreach (range(1, 10) as $i) {
        signIn($this)->assertJson(['errorCode' => 'auth/code_required']);
    }

    signIn($this)->assertStatus(429)->assertJson(['errorCode' => 'auth/too_many_codes']);
    expect(LoginLog::where('event', 'code-not-sent')->count())->toBe(1);
});

it('does not sign in when the code cannot be sent', function () {
    manager(values: ['email' => null, 'username' => 'nomail']);

    signIn($this, ['id' => 'nomail'])->assertStatus(503)->assertJson(['errorCode' => 'auth/code_sending_failed']);
    expect(Auth::guard('admin')->check())->toBeFalse()->and(LoginCode::count())->toBe(0);
});

it('skips the code for a month on a remembered device', function () {
    $user = manager();
    $token = signIn($this)->json('data.token');
    $response = $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user), 'rememberDevice' => true])->assertOk();

    $cookie = $response->getCookie(LoginCodes::DEVICE_COOKIE);
    expect($cookie->isHttpOnly())->toBeTrue()
        ->and(TrustedDevice::sole()->token_hash)->toBe(hash('sha256', $cookie->getValue()));

    $this->withCookie(LoginCodes::DEVICE_COOKIE, $cookie->getValue())->withCredentials();
    signIn($this)->assertOk();

    // Not for someone else
    $other = User::factory()->create(['email' => 'other@example.com', 'password' => Hash::make(SECRET)]);
    $other->assignRole('admin');
    signIn($this, ['id' => 'other@example.com'])->assertJson(['errorCode' => 'auth/code_required']);

    $this->travel(31)->days();
    signIn($this)->assertJson(['errorCode' => 'auth/code_required']);
});

it('forgets the devices when the password changes', function () {
    $user = manager();
    TrustedDevice::create(['user_id' => $user->id, 'token_hash' => 'x', 'name' => '', 'expires_at' => now()->addDay()]);

    $this->actingAs($user, 'admin')->postJson('/api/auth/edit-password', [
        'currentPassword' => SECRET, 'newPassword' => 'Another-password-2', 'newPasswordConfirmation' => 'Another-password-2',
    ])->assertOk();

    expect(TrustedDevice::count())->toBe(0)->and(LoginLog::sole()->event)->toBe('password-changed');
});

it('lists and forgets only the devices of the user', function () {
    $user = manager();
    $other = User::factory()->create();
    [$mine, $theirs] = array_map(fn ($owner) => TrustedDevice::create(['user_id' => $owner->id, 'token_hash' => "h{$owner->id}", 'name' => 'Firefox, macOS', 'expires_at' => now()->addDay()]), [$user, $other]);

    $list = $this->actingAs($user, 'admin')->getJson('/api/auth/trusted-devices')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->not->toHaveKey('tokenHash');

    $this->deleteJson("/api/auth/trusted-devices/{$theirs->id}")->assertOk();
    $this->deleteJson("/api/auth/trusted-devices/{$mine->id}")->assertOk();
    expect(TrustedDevice::pluck('id')->all())->toBe([$theirs->id]);
});

it('turns on only with a code received by e-mail', function () {
    LoginCodes::setEnabled(false);
    $user = manager();
    $this->actingAs($user, 'admin');

    // The general settings do not change it
    $this->putJson('/api/app-settings', ['adminTwoFactor' => '1'])->assertOk();
    expect(LoginCodes::enabled())->toBeFalse();

    $token = $this->postJson('/api/auth/two-factor/send-code')->assertOk()->json('data.token');
    $this->postJson('/api/auth/two-factor/enable', ['token' => $token, 'code' => wrongCode($user)])->assertForbidden();
    expect(LoginCodes::enabled())->toBeFalse();

    // This code does not sign anyone in
    $this->postJson('/api/auth/login/code', ['token' => $token, 'code' => lastCode($user)])->assertJson(['errorCode' => 'auth/code_expired']);

    $this->postJson('/api/auth/two-factor/enable', ['token' => $token, 'code' => lastCode($user)])->assertOk();
    expect(LoginCodes::enabled())->toBeTrue();
});

it('turns off with the password, or from the server', function () {
    $this->actingAs(manager(), 'admin');

    $this->putJson('/api/app-settings', ['admin_two_factor' => '0']);
    $this->postJson('/api/auth/two-factor/disable', ['currentPassword' => 'nope'])->assertForbidden();
    expect(LoginCodes::enabled())->toBeTrue();

    $this->postJson('/api/auth/two-factor/disable', ['currentPassword' => SECRET])->assertOk();
    expect(LoginCodes::enabled())->toBeFalse();

    LoginCodes::setEnabled(true);
    $this->artisan('creopse:admin-two-factor off')->assertSuccessful();
    expect(LoginCodes::enabled())->toBeFalse();
});

it('keeps the settings and the log from the other accounts', function () {
    $user = manager(UserRole::USER->value);
    $this->actingAs($user, 'admin');

    $this->postJson('/api/auth/two-factor/send-code')->assertForbidden();
    $this->postJson('/api/auth/two-factor/disable', ['currentPassword' => SECRET])->assertForbidden();
    $this->getJson('/api/login-logs')->assertForbidden();
});

it('logs the failed sign-ins without what may be a password', function () {
    $user = manager();

    signIn($this, ['password' => 'nope']);
    signIn($this, ['id' => 'My-Secret-1']);
    signIn($this, ['id' => 'nobody@example.com']);
    signIn($this, ['id' => 'nobody@example.com', 'guard' => 'web']);

    expect(LoginLog::orderBy('id')->get(['user_id', 'identifier'])->map(fn ($log) => [$log->user_id, $log->identifier])->all())
        ->toBe([[$user->id, null], [null, null], [null, 'nobody@example.com']]);
});

it('lists the log, newest first, by event', function () {
    $user = manager();
    signIn($this, ['password' => 'nope']);
    signIn($this);

    $this->actingAs($user, 'admin');
    $all = $this->getJson('/api/login-logs?pageSize=1')->assertOk();
    expect($all->json('data.total'))->toBe(2)
        ->and($all->json('data.items'))->toHaveCount(1)
        ->and($all->json('data.items.0.event'))->toBe('code-sent')
        ->and($this->getJson('/api/login-logs?events[]=login-failed')->json('data.items.*.event'))->toBe(['login-failed']);
});

it('deletes what is too old', function () {
    $user = manager();
    LoginLog::create(['event' => 'login', 'user_id' => $user->id])->forceFill(['created_at' => now()->subYears(2)])->save();
    LoginLog::create(['event' => 'login', 'user_id' => $user->id]);
    TrustedDevice::create(['user_id' => $user->id, 'token_hash' => 'x', 'name' => '', 'expires_at' => now()->subDay()]);

    $this->artisan('model:prune', ['--model' => [LoginLog::class, TrustedDevice::class, LoginCode::class]])->assertSuccessful();

    expect(LoginLog::count())->toBe(1)->and(TrustedDevice::count())->toBe(0);
});
