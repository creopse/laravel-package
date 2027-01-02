<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Authenticators;
use Creopse\Creopse\Traits\CompletesLogin;
use Creopse\Creopse\Traits\ConfirmsPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The authenticator app of the account that is signed in.
 */
class AuthenticatorController extends Controller
{
    use CompletesLogin, ConfirmsPassword;

    public function show(Request $request): JsonResponse
    {
        $authenticator = Authenticators::of($this->user($request));

        return $this->sendResponse([
            'enabled' => $authenticator !== null,
            'recovery_codes_left' => count($authenticator->recovery_codes ?? []),
            'last_used_at' => $authenticator?->last_used_at,
            'created_at' => $authenticator?->created_at,
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if ($refusal = $this->refuseWrongPassword($request, $user)) {
            return $refusal;
        }

        // The one in place is removed first, which is told to its owner
        if (Authenticators::of($user)) {
            return $this->sendResponse(null, ResponseStatusCode::CONFLICT, 'Already enabled', ResponseErrorCode::REQUEST_DATA_ALREADY_EXISTS);
        }

        return $this->sendResponse(Authenticators::start($user));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $codes = Authenticators::add($this->user($request), $data['code'], $request);

        return $codes instanceof ResponseErrorCode
            ? $this->codeError($codes)
            : $this->sendResponse(['recovery_codes' => $codes], ResponseStatusCode::CREATED, 'Authenticator added');
    }

    public function renewCodes(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if ($refusal = $this->refuseWrongPassword($request, $user)) {
            return $refusal;
        }

        $codes = Authenticators::renewCodes($user, $request);

        return $codes
            ? $this->sendResponse(['recovery_codes' => $codes])
            : $this->sendResponse(null, ResponseStatusCode::NOT_FOUND, 'No authenticator');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if ($refusal = $this->refuseWrongPassword($request, $user)) {
            return $refusal;
        }

        Authenticators::remove($user, $request);

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Authenticator removed');
    }

    /**
     * The guard may give the user model of the site.
     */
    private function user(Request $request): User
    {
        return User::findOrFail($request->user()->getAuthIdentifier());
    }
}
