<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Helpers\PasswordPolicy;
use Creopse\Creopse\Helpers\SitePages;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\LoginLog;
use Creopse\Creopse\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class PasswordResetController extends Controller
{
    /**
     * Handle an incoming password reset link request.
     */
    public function send(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // See RegisterRequest for why the regex is here (CVE-2026-48019).
            'email' => ['required', 'email', 'regex:/^[^\r\n]*$/'],
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        try {
            Password::sendResetLink(
                $request->only('email')
            );
        } catch (Throwable $e) {
            // An error here would tell that the address has an account
            Log::error('Could not send the password reset link: '.$e->getMessage());
        }

        // The same answer whatever happened: a distinct "we can't find a
        // user with that email address" error used to tell anyone which
        // addresses have an account.
        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            __(Password::RESET_LINK_SENT)
        );
    }

    /**
     * Handle an incoming new password request.
     */
    public function reset(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            // See RegisterRequest for why the regex is here (CVE-2026-48019).
            'email' => ['required', 'email', 'regex:/^[^\r\n]*$/'],
            'password' => ['required', 'confirmed', PasswordPolicy::complexity()],
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Whoever had access before the reset - possibly the reason
                // for it - is signed out. The broker's model is the host
                // app's, hence the lookup.
                $account = User::findOrFail($user->getAuthIdentifier());
                $account->revokeAllSessions();
                LoginLog::record(LoginLogEvent::PASSWORD_RESET, $account, $request);

                event(new PasswordReset($user));
            }
        );

        if ($status != Password::PASSWORD_RESET) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                // The same answer for an unknown address and a wrong link
                __(Password::INVALID_TOKEN),
                ResponseErrorCode::AUTH_INVALID_TOKEN
            );
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            __($status)
        );
    }

    /**
     * Handle an incoming password edition request.
     */
    public function edit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required',
            'new_password' => ['required', 'confirmed', PasswordPolicy::complexity()],
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        $user = Auth::user();

        if (! Hash::check($request->current_password, $user->password)) {
            // When the current password are incorrect
            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'Wrong password',
                ResponseErrorCode::AUTH_WRONG_PASSWORD,
            );
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        // Other sessions and tokens used to keep working with the old
        // password. The ones this request uses are kept.
        $currentToken = $request->bearerToken() ? PersonalAccessToken::findToken($request->bearerToken()) : null;

        $account = User::findOrFail($user->id);
        LoginLog::record(LoginLogEvent::PASSWORD_CHANGED, $account, $request);
        $account->revokeAllSessions(
            $request->hasSession() ? $request->session()->getId() : null,
            $currentToken?->id,
        );

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Password edited successfully'
        );
    }

    /**
     * Render the reset password form with the given request and token.
     *
     * @param  Request  $request  The HTTP request object.
     * @param  mixed  $token  The token for password reset. Defaults to null.
     * @return Response|View The rendered reset password form.
     */
    public function showResetForm(Request $request, $token = null): Response|View
    {
        if (! SitePages::has('auth/AddNewPassword')) {
            return view('creopse::account.reset-password', [
                'token' => $token,
                'email' => $request->query('email'),
                'done' => false,
            ]);
        }

        $appNameItem = AppInformation::where('key', 'name')->first();
        $appName = $appNameItem ? $appNameItem->value : config('app.name');

        return Inertia::render('auth/AddNewPassword', [
            'token' => $token,
            'email' => $request->query('email'),
            'meta' => [
                'title' => Lang::get('Reset password').' - '.$appName,
                'description' => Lang::get('Reset password'),
                'url' => $request->url(),
            ],
        ]);
    }

    /**
     * Handle an incoming password reset request submission.
     */
    public function submitResetForm(Request $request): RedirectResponse|View
    {
        $request->validate([
            'token' => 'required',
            // See RegisterRequest for why the regex is here (CVE-2026-48019).
            'email' => ['required', 'email', 'regex:/^[^\r\n]*$/'],
            'password' => ['required', 'confirmed', PasswordPolicy::complexity()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));

                $user->save();

                $user->revokeAllSessions();
                LoginLog::record(LoginLogEvent::PASSWORD_RESET, $user, $request);

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET && ! SitePages::has('auth/AddNewPassword')) {
            return view('creopse::account.reset-password', ['done' => true]);
        }

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('home.index')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }
}
