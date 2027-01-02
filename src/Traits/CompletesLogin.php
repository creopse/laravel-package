<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Enums\TokenAbility;
use Creopse\Creopse\Events\Auth\UserLoggedInEvent;
use Creopse\Creopse\Events\Auth\UserRegisteredEvent;
use Creopse\Creopse\Http\Resources\UserResource;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\LoginCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The end of every sign-in, whatever proved who the user is.
 */
trait CompletesLogin
{
    use DetectsMobileRequest;

    /**
     * Sign the user in, or send them a code first if their account needs one
     * and what they used does not count for two proofs.
     */
    protected function loginOrAskCode(Request $request, User $user, bool $remember = false, bool $hasTwoFactors = false): JsonResponse
    {
        // Before any session is opened: the panel used to turn these accounts
        // away once they were signed in
        if ($request->input('guard') === AccessGuard::ADMIN->value && ! $user->canOpenAdmin()) {
            LoginLog::record(LoginLogEvent::LOGIN_REFUSED, $user, $request);

            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Not an account of the admin panel', ResponseErrorCode::AUTH_NO_ADMIN_ACCESS);
        }

        if ($hasTwoFactors || ! LoginCodes::requiredFor($user, $request)) {
            return $this->completeLogin($request, $user, $remember);
        }

        $sent = LoginCodes::start($user, $request, remember: $remember);

        // An error, and not a success without a user: a client that does not
        // know this step must not take it for a sign-in
        return $sent instanceof ResponseErrorCode
            ? $this->codeError($sent)
            : $this->sendResponse($sent, ResponseStatusCode::FORBIDDEN, 'Code required', ResponseErrorCode::AUTH_CODE_REQUIRED);
    }

    protected function codeError(ResponseErrorCode $error): JsonResponse
    {
        [$status, $message] = match ($error) {
            ResponseErrorCode::AUTH_TOO_MANY_CODES => [ResponseStatusCode::TOO_MANY_REQUESTS, 'Too many codes'],
            ResponseErrorCode::AUTH_CODE_SENDING_FAILED => [ResponseStatusCode::SERVICE_UNAVAILABLE, 'Code not sent'],
            ResponseErrorCode::AUTH_CODE_EXPIRED => [ResponseStatusCode::FORBIDDEN, 'Code expired'],
            default => [ResponseStatusCode::FORBIDDEN, 'Wrong code'],
        };

        return $this->sendResponse(null, $status, $message, $error);
    }

    protected function completeLogin(Request $request, User $user, bool $remember = false, bool $isRegistration = false): JsonResponse
    {
        Auth::login($user, $remember);

        event($isRegistration ? new UserRegisteredEvent($user->id) : new UserLoggedInEvent($user->id));
        LoginLog::record(LoginLogEvent::LOGIN, $user, $request);

        $status = $isRegistration ? ResponseStatusCode::CREATED : ResponseStatusCode::OK;
        $message = $isRegistration ? 'User registered' : 'Logged in successfully';

        if ($this->isMobileRequest($request)) {
            $deviceName = $request->input('device_name', 'mobile-device');
            $deviceId = $request->input('device_id');

            $tokenName = $deviceId
                ? "{$deviceName} ({$deviceId})"
                : $deviceName;

            if ($deviceId) {
                $user->tokens()
                    ->where('name', 'LIKE', "%({$deviceId})%")
                    ->delete();
            }

            $token = $user->createToken($tokenName, [TokenAbility::MOBILE])->plainTextToken;

            return $this->sendResponse(
                [
                    'token' => $token,
                    'user' => new UserResource($user->load(['profile', 'roles', 'permissions'])),
                ],
                $status,
                $message
            );
        }

        $request->session()->regenerate();

        return $this->sendResponse(
            [
                'user' => new UserResource($user->load(['profile', 'roles', 'permissions'])),
            ],
            $status,
            $message
        );
    }
}
