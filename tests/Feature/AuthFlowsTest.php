<?php

use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Http\Middleware\EncryptCookies;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\ResetPasswordLink;
use Creopse\Creopse\Notifications\VerifyEmailLink;
use Creopse\Creopse\Services\LoginAttempts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

// As App\Models\User, the model a site signs its members in with
class SiteUser extends User
{
    protected $table = 'users';

    public function getForeignKey(): string
    {
        return 'user_id';
    }
}

// The profile a site gives to its members
class VisitorProfile extends Model
{
    protected $table = 'users';
}

function account(array $values = [], ?string $role = null): User
{
    $user = User::factory()->create(['password' => Hash::make('motdepasse1'), ...$values]);

    if ($role) {
        $user->assignRole($role);
    }

    return $user;
}

function mailedLink(User $user, string $notification): string
{
    return Notification::sent($user, $notification)->last()->toMail($user)->actionUrl;
}

beforeEach(function () {
    config(['app.url' => 'http://localhost']);
    File::ensureDirectoryExists(resource_path('js/pages'));

    // The install copies them into the project
    app()->bind('App\\Http\\Middleware\\EncryptCookies', EncryptCookies::class);
    app()->bind('App\\Http\\Middleware\\VerifyCsrfToken', ValidateCsrfToken::class);
    app()->bind('App\\Http\\Middleware\\HandleInertiaRequests', SubstituteBindings::class);
});

afterEach(fn () => File::deleteDirectory(resource_path('js/pages')));

it('sends the links of the managers to the panel, and the others to the site', function (?string $admin, string $start) {
    config(['creopse.admin_url' => $admin]);
    Notification::fake();
    $manager = account(['email' => 'manager@example.com'], UserRole::SUPER_ADMIN->value);
    $member = account(['email' => 'member@example.com'], UserRole::USER->value);
    config(['auth.providers.users.model' => User::class]);

    foreach ([$manager, $member] as $user) {
        $this->postJson('/api/auth/send-password-link', ['email' => $user->email])->assertOk();
        $user->sendEmailVerificationNotification();
    }

    expect(mailedLink($manager, ResetPasswordLink::class))->toStartWith($start.'/add-new-password/')->toEndWith('?email=manager%40example.com')
        ->and(mailedLink($manager, VerifyEmailLink::class))->toStartWith($start.'/verify-email/'.$manager->id.'/')->toContain('signature=')
        ->and(mailedLink($member, ResetPasswordLink::class))->toStartWith('http://localhost/reset-password/')
        ->and(mailedLink($member, VerifyEmailLink::class))->toStartWith('http://localhost/verify-email/');
})->with([
    'panel on the site' => [null, 'http://localhost/creopse'],
    'same address' => ['http://localhost', 'http://localhost/creopse'],
    'own domain' => ['https://admin.example.com', 'https://admin.example.com'],
]);

it('recognises a manager through the model of the site, and writes in their language', function () {
    Notification::fake();
    $manager = account(['email' => 'manager@example.com', 'preferences' => ['locale' => 'fr']], UserRole::SUPER_ADMIN->value);
    config(['auth.providers.users.model' => SiteUser::class]);

    $this->postJson('/api/auth/send-password-link', ['email' => $manager->email])->assertOk();

    $user = SiteUser::find($manager->id);
    app()->setLocale($user->preferredLocale());
    $mail = Notification::sent($user, ResetPasswordLink::class)->last()->toMail($user);
    expect($mail->actionUrl)->toStartWith('http://localhost/creopse/add-new-password/')
        ->and($mail->subject)->toBe('Réinitialisation de votre mot de passe');
});

it('verifies the address of a manager from the panel', function () {
    Notification::fake();
    $manager = account(['email_verified_at' => null], UserRole::SUPER_ADMIN->value);
    $manager->sendEmailVerificationNotification();
    $path = str_replace('http://localhost/creopse', '/api/auth', mailedLink($manager, VerifyEmailLink::class));

    $this->actingAs($manager, 'admin')->getJson($path)->assertOk();
    expect($manager->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('resets a password on a site that has no page for it', function () {
    Mail::fake();
    config(['auth.providers.users.model' => User::class]);
    $user = account(['email' => 'member@example.com']);
    $token = Password::createToken($user);

    $this->get("/reset-password/{$token}?email=member@example.com")->assertOk()
        ->assertSee('name="password_confirmation"', false)->assertSee('member@example.com');

    $this->from('/reset-password/x')->post('/reset-password', ['token' => 'wrong', 'email' => 'member@example.com', 'password' => 'nouveau-1', 'password_confirmation' => 'nouveau-1'])
        ->assertRedirect('/reset-password/x')->assertSessionHasErrors('email');

    $this->post('/reset-password', ['token' => $token, 'email' => 'member@example.com', 'password' => 'nouveau-1', 'password_confirmation' => 'nouveau-1'])
        ->assertOk()->assertDontSee('name="password"', false);
    expect(Hash::check('nouveau-1', $user->fresh()->password))->toBeTrue();
});

it('verifies an address, signed in or not, on a site that has no page for it', function (bool $signedIn) {
    Notification::fake();
    $user = account(['email_verified_at' => null], UserRole::USER->value);
    $user->sendEmailVerificationNotification();

    if ($signedIn) {
        $this->actingAs($user);
    }

    $this->get(mailedLink($user, VerifyEmailLink::class))->assertOk()->assertSee(__('creopse::auth.email_verified_successfully'));
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([true, false]);

it('answers the same when the e-mail cannot leave', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1]]);
    account(['email' => 'known@example.com']);

    $known = $this->postJson('/api/auth/send-password-link', ['email' => 'known@example.com'])->assertOk();
    $unknown = $this->postJson('/api/auth/send-password-link', ['email' => 'unknown@example.com'])->assertOk();
    expect($known->json())->toBe($unknown->json());
});

it('tells that a reset link is no longer valid, whoever it is for', function (string $email) {
    account(['email' => 'known@example.com']);

    $this->postJson('/api/auth/reset-password', ['token' => 'x', 'email' => $email, 'password' => 'nouveau-1', 'passwordConfirmation' => 'nouveau-1'])
        ->assertUnprocessable()->assertJsonPath('errorCode', 'auth/invalid_token')->assertJsonPath('message', __('passwords.token'));
})->with(['known@example.com', 'unknown@example.com']);

it('opens no session of the panel for a visitor of the site', function (array $values, ?string $role, bool $allowed) {
    account(['email' => 'someone@example.com', ...$values], $role);

    $response = $this->postJson('/api/auth/login', ['id' => 'someone@example.com', 'password' => 'motdepasse1', 'guard' => 'admin']);

    $allowed ? $response->assertOk() : $response->assertForbidden()->assertJsonPath('errorCode', 'auth/no_admin_access');
    expect(Auth::guard('admin')->check())->toBe($allowed);
})->with([
    'member' => [[], 'user', false],
    'other profile' => [['profile_type' => VisitorProfile::class], null, false],
    'manager' => [[], 'super-admin', true],
    'new account of the panel' => [[], null, true],
]);

it('lets nobody take the address of someone else as a username', function () {
    $victim = account(['email' => 'victim@example.com']);
    $this->actingAs(account(), 'web')->postJson('/api/auth/edit-username', ['username' => 'victim@example.com'])->assertUnprocessable();

    // Taken before the rule existed
    account(['username' => 'victim@example.com', 'password' => Hash::make('something-else-1')]);
    Auth::forgetGuards();
    $this->postJson('/api/auth/login', ['id' => 'victim@example.com', 'password' => 'motdepasse1', 'guard' => 'web'])
        ->assertOk()->assertJsonPath('data.user.id', $victim->id);
});

it('still offers a new password after wrong ones', function () {
    foreach (range(1, 6) as $i) {
        $last = $this->postJson('/api/auth/login', ['id' => 'x', 'password' => 'x']);
    }

    $last->assertStatus(429);
    $this->postJson('/api/auth/send-password-link', ['email' => 'x@example.com'])->assertOk();
});

it('stops guessing the password of an account from many addresses, but not its owner', function () {
    $user = account(['email' => 'manager@example.com'], UserRole::SUPER_ADMIN->value);
    $signIn = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/auth/login', ['id' => 'manager@example.com', 'password' => 'motdepasse1', 'guard' => 'admin']);

    $signIn('10.0.0.1')->assertOk();
    expect(LoginLog::where('event', 'login')->value('ip_address'))->toBe('10.0.0.1');

    foreach (range(1, LoginAttempts::MAX) as $i) {
        LoginAttempts::failed($user);
    }

    $signIn('10.0.0.2')->assertStatus(429);
    $signIn('10.0.0.1')->assertOk();
    expect(RateLimiter::attempts("creopse-login:{$user->id}"))->toBe(0);
});

it('asks to verify the new address after a change', function () {
    Notification::fake();
    Mail::fake();
    $user = account(['email' => 'old@example.com'], UserRole::USER->value);

    $this->actingAs($user, 'web')->postJson('/api/auth/edit-email', ['email' => 'new@example.com', 'currentPassword' => 'motdepasse1'])->assertOk();

    Notification::assertSentTo($user, VerifyEmailLink::class);
    Notification::assertNotSentTo($user, ResetPasswordLink::class);
});
