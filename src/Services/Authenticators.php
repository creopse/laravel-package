<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\TrustedDevice;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserAuthenticator;
use Creopse\Creopse\Notifications\AuthenticatorNotification;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The authenticator app of an account, which gives the codes of its sign-ins
 * in place of the e-mails. Each person chooses to have one.
 */
class Authenticators
{
    public const RECOVERY_CODES = 8;

    public const SETUP_SECONDS = 900;

    /**
     * Wrong codes of an account in a day. Three codes are right at any time:
     * without this limit, someone with the password would end up finding one.
     * The recovery codes are too long for that, and are still taken.
     */
    public const MAX_WRONG_PER_DAY = 20;

    /** Without the characters that look alike */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function of(User $user): ?UserAuthenticator
    {
        return UserAuthenticator::where('user_id', $user->id)->first();
    }

    /**
     * Give the secret to put in the app. Nothing changes for the account until
     * the app has given a right code.
     *
     * @return array{secret: string, uri: string}
     */
    public static function start(User $user): array
    {
        $secret = Totp::secret();
        Cache::put(self::setupKey($user), Crypt::encryptString($secret), self::SETUP_SECONDS);

        return ['secret' => $secret, 'uri' => Totp::uri(
            $secret,
            (string) (AppInformation::where('key', 'name')->value('value') ?: config('app.name')),
            (string) ($user->email ?: $user->username),
        )];
    }

    /**
     * @return array<int, string>|ResponseErrorCode the recovery codes, which are never shown again
     */
    public static function add(User $user, string $code, Request $request): array|ResponseErrorCode
    {
        $encrypted = Cache::get(self::setupKey($user));

        if (! is_string($encrypted) || self::of($user)) {
            return ResponseErrorCode::AUTH_CODE_EXPIRED;
        }

        $secret = Crypt::decryptString($encrypted);
        $step = Totp::stepOf($secret, self::clean($code));

        if ($step === null) {
            return ResponseErrorCode::AUTH_CODE_VERIFICATION_FAILED;
        }

        $codes = self::newCodes();

        try {
            UserAuthenticator::create([
                'user_id' => $user->id,
                'secret' => $secret,
                'recovery_codes' => self::hashes($codes),
                'last_step' => $step,
            ]);
        } catch (UniqueConstraintViolationException) {
            return ResponseErrorCode::AUTH_CODE_EXPIRED;
        }

        Cache::forget(self::setupKey($user));
        // They were let in, or would be, by something weaker
        LoginCode::where('user_id', $user->id)->where('purpose', LoginCode::PURPOSE_LOGIN)->delete();
        TrustedDevice::where('user_id', $user->id)->delete();

        LoginLog::record(LoginLogEvent::AUTHENTICATOR_ADDED, $user, $request);
        self::tell($user, 'added');

        return $codes;
    }

    /**
     * The former codes no longer work.
     *
     * @return array<int, string>|null
     */
    public static function renewCodes(User $user, Request $request): ?array
    {
        $authenticator = self::of($user);

        if (! $authenticator) {
            return null;
        }

        $codes = self::newCodes();
        $authenticator->update(['recovery_codes' => self::hashes($codes)]);
        LoginLog::record(LoginLogEvent::RECOVERY_CODES_RENEWED, $user, $request);

        return $codes;
    }

    public static function remove(User $user, ?Request $request = null): bool
    {
        if (! UserAuthenticator::where('user_id', $user->id)->delete()) {
            return false;
        }

        RateLimiter::clear(self::wrongKey($user));

        if ($request) {
            LoginLog::record(LoginLogEvent::AUTHENTICATOR_REMOVED, $user, $request);
        }

        self::tell($user, 'removed');

        return true;
    }

    /**
     * Check a code of the app, or a recovery code. Each one is taken once.
     */
    public static function check(User $user, string $input, Request $request): ?ResponseErrorCode
    {
        $input = self::clean($input);
        $fromApp = preg_match('/^\d{6}$/', $input) === 1;

        if ($fromApp && RateLimiter::tooManyAttempts(self::wrongKey($user), self::MAX_WRONG_PER_DAY)) {
            LoginLog::record(LoginLogEvent::CODE_FAILED, $user, $request);

            return ResponseErrorCode::AUTH_TOO_MANY_CODES;
        }

        $left = null;

        // Locked: the same code sent twice together is taken once
        $right = DB::transaction(function () use ($user, $input, $fromApp, &$left) {
            $authenticator = UserAuthenticator::where('user_id', $user->id)->lockForUpdate()->first();

            if (! $authenticator) {
                return false;
            }

            if ($fromApp) {
                $step = self::stepOf($authenticator, $input);

                return $step !== null
                    && $step > $authenticator->last_step
                    && $authenticator->update(['last_step' => $step, 'last_used_at' => now()]);
            }

            $kept = array_values(array_diff($authenticator->recovery_codes, self::hashes([$input])));
            $left = count($kept);

            return $left < count($authenticator->recovery_codes)
                && $authenticator->update(['recovery_codes' => $kept, 'last_used_at' => now()]);
        });

        if (! $right) {
            if ($fromApp) {
                RateLimiter::hit(self::wrongKey($user), 24 * 3600);
            }

            LoginLog::record(LoginLogEvent::CODE_FAILED, $user, $request);

            return ResponseErrorCode::AUTH_CODE_VERIFICATION_FAILED;
        }

        RateLimiter::clear(self::wrongKey($user));

        if (! $fromApp) {
            LoginLog::record(LoginLogEvent::RECOVERY_CODE_USED, $user, $request);
            self::tell($user, 'recovery_used', (int) $left);
        }

        return null;
    }

    private static function stepOf(UserAuthenticator $authenticator, string $code): ?int
    {
        try {
            return Totp::stepOf($authenticator->secret, $code);
        } catch (DecryptException) {
            Log::error("The authenticator app of user {$authenticator->user_id} cannot be read: APP_KEY has changed. Remove it with creopse:remove-authenticator.");

            return null;
        }
    }

    /**
     * The owner of the account learns of what they did not do.
     */
    private static function tell(User $user, string $change, int $left = 0): void
    {
        if ($user->email) {
            rescue(fn () => $user->notify(new AuthenticatorNotification($change, $left)));
        }
    }

    /**
     * @return array<int, string>
     */
    private static function newCodes(): array
    {
        return array_map(function () {
            $code = '';

            for ($i = 0; $i < 10; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            return substr($code, 0, 5).'-'.substr($code, 5);
        }, range(1, self::RECOVERY_CODES));
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    private static function hashes(array $codes): array
    {
        return array_map(fn (string $code) => hash_hmac('sha256', 'recovery|'.self::clean($code), (string) config('app.key')), $codes);
    }

    private static function clean(string $code): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $code));
    }

    private static function setupKey(User $user): string
    {
        return "creopse-authenticator:{$user->id}";
    }

    private static function wrongKey(User $user): string
    {
        return "creopse-authenticator-wrong:{$user->id}";
    }
}
