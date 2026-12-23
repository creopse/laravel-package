<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Http\Requests\Auth\LoginRequest;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\LoginAttempts;
use Creopse\Creopse\Traits\CompletesLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    use CompletesLogin;

    /**
     * A precomputed bcrypt hash with no known matching password, used to keep
     * the failure path for an unknown identifier as slow as a real password
     * check (see SEC-11 below).
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$AkgWUHWghFnZ1EwWIqfhQ.ueFcvVCvDn5n8t5i49wDdZ5AeZQ2tqa';

    /**
     * Handle an incoming authentication request.
     */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        if ($request->has('guard')) {
            Auth::shouldUse($request->input('guard'));
        }

        // The e-mail first: a username can look like the address of someone else
        // on the accounts created before UsernameRule
        $userFound = User::where('email', $credentials['id'])->first()
            ?? User::where('username', $credentials['id'])->first();

        if ($userFound && LoginAttempts::exceeded($userFound, $request)) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::TOO_MANY_REQUESTS,
                'Too many attempts'
            );
        }

        // SEC-11: credentials are verified before anything about the
        // account (existence or disabled status) is revealed. Returning a
        // distinct "user not found" / "wrong password" / "user disabled"
        // response ahead of the password check let an attacker enumerate
        // valid and disabled accounts without ever knowing a password. A
        // dummy hash check keeps the "unknown identifier" path taking as
        // long as a real one, closing the timing side-channel too.
        //
        // The password is checked against the account found above rather
        // than through Auth::attempt(), which looked the account up again
        // by email: for an account without one (phone sign-up), that
        // matched whichever email-less account came first. Auth::attempt()
        // also opened the session before the disabled check below, so a
        // refused login still left a disabled account signed in.
        if ($userFound) {
            $credentialsValid = Hash::check($credentials['password'], (string) $userFound->password);
        } else {
            Hash::check($credentials['password'], self::DUMMY_PASSWORD_HASH);
            $credentialsValid = false;
        }

        if (! $credentialsValid) {
            if ($userFound) {
                LoginAttempts::failed($userFound);
                LoginLog::record(LoginLogEvent::LOGIN_FAILED, $userFound, $request);
            } elseif ($request->input('guard') === AccessGuard::ADMIN->value) {
                LoginLog::recordUnknown($credentials['id'], $request);
            }

            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'Invalid credentials',
                ResponseErrorCode::AUTH_INVALID_CREDENTIALS,
            );
        }

        LoginAttempts::clear($userFound);

        if ($userFound->account_status == AccountStatus::DISABLED->value) {

            // When the user is disabled
            LoginLog::record(LoginLogEvent::LOGIN_REFUSED, $userFound, $request);

            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'User disabled',
                ResponseErrorCode::AUTH_USER_DISABLED,
            );
        }

        return $this->loginOrAskCode($request, $userFound, (bool) ($credentials['remember'] ?? false));
    }
}
