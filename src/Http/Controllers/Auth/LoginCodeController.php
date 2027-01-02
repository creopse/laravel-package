<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Services\LoginCodes;
use Creopse\Creopse\Traits\CompletesLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The second step of a sign-in: the code received by e-mail, or the one
 * of the authenticator app.
 */
class LoginCodeController extends Controller
{
    use CompletesLogin;

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'code' => ['required', 'string', 'max:20'],
            'remember_device' => ['sometimes', 'boolean'],
        ]);

        $code = LoginCodes::find($data['token'], LoginCode::PURPOSE_LOGIN, LoginCode::PURPOSE_APP);
        $user = $code?->user;

        if (! $code || ! $user) {
            return $this->codeError(ResponseErrorCode::AUTH_CODE_EXPIRED);
        }

        if ($error = LoginCodes::verify($code, $data['code'], $request)) {
            return $this->codeError($error);
        }

        // It may have been disabled since the password was checked
        if ($user->account_status == AccountStatus::DISABLED->value) {
            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'User disabled', ResponseErrorCode::AUTH_USER_DISABLED);
        }

        if ($code->guard) {
            Auth::shouldUse($code->guard);
        }

        if ($data['remember_device'] ?? false) {
            LoginCodes::trust($user, $request);
        }

        return $this->completeLogin($request, $user, $code->remember);
    }

    public function resend(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string']]);

        $code = LoginCodes::find($data['token'], LoginCode::PURPOSE_LOGIN);

        // An expired request would let an old token send codes for ever
        if (! $code || $code->expires_at->isPast()) {
            return $this->codeError(ResponseErrorCode::AUTH_CODE_EXPIRED);
        }

        $error = LoginCodes::resend($code, $request);

        return $error
            ? $this->codeError($error)
            : $this->sendResponse(null, ResponseStatusCode::OK, 'Code sent');
    }
}
