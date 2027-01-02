<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\LoginAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * An open session alone must not be enough to change how an account signs in.
 */
trait ConfirmsPassword
{
    /**
     * @return JsonResponse|null the refusal, or null when the password is right
     */
    protected function refuseWrongPassword(Request $request, User $user): ?JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);

        if (LoginAttempts::exceeded($user, $request)) {
            return $this->sendResponse(null, ResponseStatusCode::TOO_MANY_REQUESTS, 'Too many attempts');
        }

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            LoginAttempts::failed($user);

            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Wrong password', ResponseErrorCode::AUTH_WRONG_PASSWORD);
        }

        LoginAttempts::clear($user);

        return null;
    }
}
