<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Wrong passwords of one account, wherever they come from: the limit of the
 * route only counts the ones of an address.
 */
class LoginAttempts
{
    public const MAX = 20;

    public const MINUTES = 10;

    /**
     * An address the account already signed in from is let through, or anyone
     * could keep the owner out by trying passwords.
     */
    public static function exceeded(User $user, Request $request): bool
    {
        return RateLimiter::tooManyAttempts(self::key($user), self::MAX)
            && ! LoginLog::where('user_id', $user->id)
                ->where('event', LoginLogEvent::LOGIN->value)
                ->where('ip_address', $request->ip())
                ->exists();
    }

    public static function failed(User $user): void
    {
        RateLimiter::hit(self::key($user), self::MINUTES * 60);
    }

    public static function clear(User $user): void
    {
        RateLimiter::clear(self::key($user));
    }

    private static function key(User $user): string
    {
        return "creopse-login:{$user->id}";
    }
}
