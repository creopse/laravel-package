<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Helpers\UserAgent;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserPasskey;
use Creopse\Creopse\Notifications\PasskeyAddedNotification;
use Creopse\Creopse\Services\LoginAttempts;
use Creopse\Creopse\Services\Passkeys;
use Creopse\Creopse\Traits\CompletesLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Signing in with a passkey, and the passkeys of an account.
 */
class PasskeyController extends Controller
{
    use CompletesLogin;

    public function __construct(private readonly Passkeys $passkeys) {}

    public function loginOptions(Request $request): JsonResponse
    {
        return $this->sendResponse($this->passkeys->startLogin($request));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'string', 'max:20000'],
            'guard' => ['sometimes', 'nullable', 'string', 'in:web,admin'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $passkey = $this->passkeys->login($request, $data['token'], $data['credential']);

        if ($passkey instanceof ResponseErrorCode) {
            return $this->refused($passkey);
        }

        // None for a deleted account
        $user = $passkey->user;

        if (! $user) {
            return $this->refused(ResponseErrorCode::AUTH_PASSKEY_UNKNOWN);
        }

        if ($user->account_status == AccountStatus::DISABLED->value) {
            LoginLog::record(LoginLogEvent::LOGIN_REFUSED, $user, $request);

            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'User disabled', ResponseErrorCode::AUTH_USER_DISABLED);
        }

        if ($data['guard'] ?? null) {
            Auth::shouldUse($data['guard']);
        }

        return $this->loginOrAskCode($request, $user, (bool) ($data['remember'] ?? false), hasTwoFactors: true);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->sendResponse(
            UserPasskey::where('user_id', $this->user($request)->id)
                ->latest('id')
                ->get(['id', 'name', 'last_used_at', 'created_at'])
        );
    }

    /**
     * The password is asked for: an open session alone must not be enough to
     * leave oneself a way back in.
     */
    public function options(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $user = $this->user($request);

        if (LoginAttempts::exceeded($user, $request)) {
            return $this->sendResponse(null, ResponseStatusCode::TOO_MANY_REQUESTS, 'Too many attempts');
        }

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            LoginAttempts::failed($user);

            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Wrong password', ResponseErrorCode::AUTH_WRONG_PASSWORD);
        }

        LoginAttempts::clear($user);

        if (UserPasskey::where('user_id', $user->id)->count() >= Passkeys::MAX_PER_USER) {
            return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Too many passkeys', ResponseErrorCode::AUTH_TOO_MANY_PASSKEYS);
        }

        return $this->sendResponse($this->passkeys->startAdding($user, $request));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'string', 'max:20000'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $user = $this->user($request);
        $name = ($data['name'] ?? null) ?: UserAgent::describe($request->userAgent()) ?? '';
        $passkey = $this->passkeys->add($user, $request, $data['token'], $data['credential'], $name);

        if ($passkey instanceof ResponseErrorCode) {
            return $this->refused($passkey);
        }

        LoginLog::record(LoginLogEvent::PASSKEY_ADDED, $user, $request);

        // The owner of the account learns of one they did not add
        if ($user->email) {
            rescue(fn () => $user->notify(new PasskeyAddedNotification($passkey->name)));
        }

        return $this->sendResponse($passkey->only(['id', 'name', 'last_used_at', 'created_at']), ResponseStatusCode::CREATED, 'Passkey added');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        UserPasskey::where('user_id', $this->user($request)->id)->findOrFail($id)->update($data);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Passkey renamed');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->user($request);

        if (UserPasskey::where('user_id', $user->id)->whereKey($id)->delete()) {
            LoginLog::record(LoginLogEvent::PASSKEY_REMOVED, $user, $request);
        }

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Passkey removed');
    }

    private function refused(ResponseErrorCode $error): JsonResponse
    {
        return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, 'Passkey refused', $error);
    }

    /**
     * The guard may give the user model of the site.
     */
    private function user(Request $request): User
    {
        return User::findOrFail($request->user()->getAuthIdentifier());
    }
}
