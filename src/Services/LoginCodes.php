<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Helpers\UserAgent;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\TrustedDevice;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\LoginCodeNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * The code that finishes a sign-in: the one of the authenticator app for the
 * accounts that have one, or else a code sent by e-mail to the accounts that
 * manage the site, when it is asked for in the settings of the admin panel.
 */
class LoginCodes
{
    public const SETTING = 'adminTwoFactor';

    public const DEVICE_COOKIE = 'creopse_device';

    public const VALID_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const DEVICE_DAYS = 30;

    /**
     * Codes an account can receive in an hour. With the attempts each one
     * allows, it also bounds the guesses of someone who has the password.
     */
    public const MAX_PER_HOUR = 10;

    public static function enabled(): bool
    {
        return (bool) AppSetting::where('key', self::SETTING)->value('value');
    }

    public static function setEnabled(bool $enabled): void
    {
        AppSetting::updateOrCreate(['key' => self::SETTING], ['value' => $enabled ? '1' : '0']);
    }

    /**
     * Whether this sign-in needs a code. It depends on the account and not on
     * the page it comes from: the site and its mobile application open the
     * same doors as the admin panel.
     */
    public static function requiredFor(User $user, Request $request): bool
    {
        return (Authenticators::of($user) || (self::enabled() && $user->hasAdminAccess()))
            && ! self::isTrusted($user, $request);
    }

    /**
     * Wait for the code of a sign-in, from the app of the account or by e-mail.
     *
     * @return array{token: string, method: string, email?: string}|ResponseErrorCode
     */
    public static function startLogin(User $user, Request $request, bool $remember): array|ResponseErrorCode
    {
        if (! Authenticators::of($user)) {
            $sent = self::start($user, $request, remember: $remember);

            return $sent instanceof ResponseErrorCode ? $sent : [...$sent, 'method' => 'email'];
        }

        $token = Str::random(64);

        LoginCode::create([
            'user_id' => $user->id,
            'purpose' => LoginCode::PURPOSE_APP,
            'token_hash' => hash('sha256', $token),
            'code_hash' => '',
            'guard' => $request->input('guard'),
            'remember' => $remember,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(self::VALID_MINUTES),
        ]);

        return ['token' => $token, 'method' => 'app'];
    }

    /**
     * Send a code.
     *
     * @return array{token: string, email: string}|ResponseErrorCode what to give back with the code, or why there is none
     */
    public static function start(User $user, Request $request, string $purpose = LoginCode::PURPOSE_LOGIN, bool $remember = false): array|ResponseErrorCode
    {
        $token = Str::random(64);

        $code = new LoginCode([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $token),
            'guard' => $request->input('guard'),
            'remember' => $remember,
        ]);

        $error = self::send($code, $user, $request);

        return $error ?? ['token' => $token, 'email' => self::mask($user->email)];
    }

    public static function resend(LoginCode $code, Request $request): ?ResponseErrorCode
    {
        if (! $code->user || $code->sent_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            return ResponseErrorCode::AUTH_TOO_MANY_CODES;
        }

        return self::send($code, $code->user, $request);
    }

    public static function find(string $token, string ...$purposes): ?LoginCode
    {
        return LoginCode::where('token_hash', hash('sha256', $token))->whereIn('purpose', $purposes)->first();
    }

    /**
     * Check a code, which then cannot be used again.
     */
    public static function verify(LoginCode $code, string $input, Request $request): ?ResponseErrorCode
    {
        // Counted by the database before looking at the code: requests sent
        // together cannot share an attempt
        $counted = LoginCode::whereKey($code->id)
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if (! $counted) {
            return ResponseErrorCode::AUTH_CODE_EXPIRED;
        }

        if ($code->purpose === LoginCode::PURPOSE_APP) {
            $error = $code->user
                ? Authenticators::check($code->user, $input, $request)
                : ResponseErrorCode::AUTH_CODE_EXPIRED;

            if ($error) {
                return $error;
            }

            return LoginCode::whereKey($code->id)->delete() ? null : ResponseErrorCode::AUTH_CODE_EXPIRED;
        }

        $input = preg_replace('/\s+/', '', $input);

        if (! hash_equals($code->code_hash, self::hash($code, $input))) {
            LoginLog::record(LoginLogEvent::CODE_FAILED, $code->user, $request);

            return ResponseErrorCode::AUTH_CODE_VERIFICATION_FAILED;
        }

        return LoginCode::whereKey($code->id)->delete() ? null : ResponseErrorCode::AUTH_CODE_EXPIRED;
    }

    /**
     * Let this browser sign in without a code for a while.
     */
    public static function trust(User $user, Request $request): void
    {
        $token = Str::random(64);

        TrustedDevice::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'name' => UserAgent::describe($request->userAgent()) ?? '',
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DEVICE_DAYS),
        ]);

        // Encrypted, and out of reach of JavaScript
        Cookie::queue(Cookie::make(
            self::DEVICE_COOKIE,
            $token,
            self::DEVICE_DAYS * 24 * 60,
            secure: config('session.secure') ?? $request->isSecure(),
            httpOnly: true,
        ));

        LoginLog::record(LoginLogEvent::DEVICE_TRUSTED, $user, $request);
    }

    public static function currentDevice(User $user, Request $request): ?TrustedDevice
    {
        $token = $request->cookie(self::DEVICE_COOKIE);

        return is_string($token) && $token !== ''
            ? TrustedDevice::where('user_id', $user->id)
                ->where('token_hash', hash('sha256', $token))
                ->where('expires_at', '>', now())
                ->first()
            : null;
    }

    private static function isTrusted(User $user, Request $request): bool
    {
        $device = self::currentDevice($user, $request);

        $device?->update(['last_used_at' => now(), 'ip_address' => $request->ip()]);

        return $device !== null;
    }

    private static function send(LoginCode $code, User $user, Request $request): ?ResponseErrorCode
    {
        $limit = "creopse-login-code:{$user->id}";

        if (RateLimiter::tooManyAttempts($limit, self::MAX_PER_HOUR)) {
            LoginLog::record(LoginLogEvent::CODE_NOT_SENT, $user, $request);

            return ResponseErrorCode::AUTH_TOO_MANY_CODES;
        }

        RateLimiter::hit($limit, 3600);

        $plain = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            if (! $user->email) {
                throw new \RuntimeException('the account has no e-mail address');
            }

            $user->notifyNow(new LoginCodeNotification($plain));
        } catch (Throwable $e) {
            Log::error("Could not send the sign-in code of user {$user->id}: {$e->getMessage()}");
            LoginLog::record(LoginLogEvent::CODE_NOT_SENT, $user, $request);

            return ResponseErrorCode::AUTH_CODE_SENDING_FAILED;
        }

        $code->fill([
            'code_hash' => self::hash($code, $plain),
            'attempts' => 0,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(self::VALID_MINUTES),
        ])->save();

        LoginLog::record(LoginLogEvent::CODE_SENT, $user, $request);

        return null;
    }

    /**
     * Six digits are found in no time from a plain hash: this one needs the
     * key of the application.
     */
    private static function hash(LoginCode $code, string $plain): string
    {
        return hash_hmac('sha256', $code->getAttribute('token_hash').'|'.$plain, (string) config('app.key'));
    }

    private static function mask(string $email): string
    {
        return Str::mask($email, '*', 1, max(1, (int) strrpos($email, '@') - 1));
    }
}
