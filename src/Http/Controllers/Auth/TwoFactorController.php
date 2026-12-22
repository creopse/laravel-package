<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\LoginCode;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\TrustedDevice;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\LoginCodes;
use Creopse\Creopse\Traits\CompletesLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Asking for a code at each sign-in, or not, and the devices that skip it.
 */
class TwoFactorController extends Controller
{
    use CompletesLogin;

    /**
     * Send a code to the person who wants to turn the setting on: it proves
     * that the e-mails of the site arrive.
     */
    public function sendCode(Request $request): JsonResponse
    {
        $sent = LoginCodes::start($this->user($request), $request, LoginCode::PURPOSE_ENABLE);

        return $sent instanceof ResponseErrorCode
            ? $this->codeError($sent)
            : $this->sendResponse($sent, ResponseStatusCode::OK, 'Code sent');
    }

    public function enable(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = $this->user($request);
        $code = LoginCodes::find($data['token'], LoginCode::PURPOSE_ENABLE);

        if ($code?->user_id !== $user->id) {
            return $this->codeError(ResponseErrorCode::AUTH_CODE_EXPIRED);
        }

        if ($error = LoginCodes::verify($code, $data['code'], $request)) {
            return $this->codeError($error);
        }

        LoginCodes::setEnabled(true);
        LoginLog::record(LoginLogEvent::TWO_FACTOR_ENABLED, $user, $request);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Two-factor authentication enabled');
    }

    /**
     * The password is asked for again: an open session alone must not be
     * enough to weaken the sign-in of everyone.
     */
    public function disable(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $user = $this->user($request);

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Wrong password', ResponseErrorCode::AUTH_WRONG_PASSWORD);
        }

        LoginCodes::setEnabled(false);
        LoginLog::record(LoginLogEvent::TWO_FACTOR_DISABLED, $user, $request);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Two-factor authentication disabled');
    }

    public function devices(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $current = LoginCodes::currentDevice($user, $request);

        return $this->sendResponse(
            TrustedDevice::where('user_id', $user->id)
                ->where('expires_at', '>', now())
                ->latest('last_used_at')
                ->get()
                ->map(fn (TrustedDevice $device) => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'ip_address' => $device->ip_address,
                    'last_used_at' => $device->last_used_at,
                    'expires_at' => $device->expires_at,
                    'is_current' => $device->is($current),
                ])
        );
    }

    public function forgetDevice(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);

        if (TrustedDevice::where('user_id', $user->id)->whereKey($id)->delete()) {
            LoginLog::record(LoginLogEvent::DEVICE_FORGOTTEN, $user, $request);
        }

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Device forgotten');
    }

    /**
     * The guard may give the user model of the site.
     */
    private function user(Request $request): User
    {
        return User::findOrFail($request->user()->getAuthIdentifier());
    }
}
