<?php

namespace Creopse\Creopse\Http\Controllers\Auth;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Events\Auth\EmailVerifiedEvent;
use Creopse\Creopse\Helpers\SitePages;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Http\Resources\UserResource;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function send(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Email already verified',
                ResponseErrorCode::AUTH_EMAIL_ALREADY_VERIFIED
            );
        }

        $request->user()->sendEmailVerificationNotification();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Verification email sent successfully'
        );
    }

    /**
     * Mark the authenticated user's email address as verified.
     */
    public function verify(EmailVerificationRequest $request): JsonResponse
    {
        // The admin forwards the signed link's expires/signature here. They
        // used to be ignored: an account could verify an address it doesn't
        // own with nothing more than sha1() of it. The signature covers the
        // link's own (web) route, so it is checked against that URL.
        $signedLink = Request::create(route('verification.verify', [
            'id' => $request->route('id'),
            'hash' => $request->route('hash'),
            'expires' => $request->query('expires'),
            'signature' => $request->query('signature'),
        ]));

        if (! URL::hasValidSignature($signedLink)) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'Invalid verification link',
                ResponseErrorCode::AUTH_INVALID_TOKEN
            );
        }

        if ($request->user()->hasVerifiedEmail()) {

            return $this->sendResponse(
                null,
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Email already verified',
                ResponseErrorCode::AUTH_EMAIL_ALREADY_VERIFIED
            );
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new EmailVerifiedEvent($request->user()->id));
        }

        return $this->sendResponse(
            [
                'user' => new UserResource($request->user()->load(['profile', 'roles', 'permissions'])),
            ],
            ResponseStatusCode::OK,
            'Email verified successfully'
        );
    }

    /**
     * Verify the user's email manually by checking the provided ID and hash.
     *
     * @param  Request  $request  The HTTP request object.
     * @param  int  $id  The ID of the user to verify.
     * @param  string  $hash  The hash to verify the email.
     * @return RedirectResponse|Response|View The response indicating the verification status.
     */
    public function verifyManually(Request $request, int $id, string $hash): RedirectResponse|Response|View
    {
        // If data not provided redirect to home
        if ($id > 0 && $hash) {

            $user = User::find($id);

            if ($user && ! SitePages::has('auth/VerifyEmail')) {
                return $this->plainPage($user, $hash);
            }

            if ($user) {
                $appNameItem = AppInformation::where('key', 'name')->first();
                $appName = $appNameItem ? $appNameItem->value : config('app.name');

                if ($user->hasVerifiedEmail()) {
                    return Inertia::render('auth/VerifyEmail', [
                        'alreadyVerified' => true,
                        'meta' => [
                            'title' => Lang::get('Verify email').' - '.$appName,
                            'description' => Lang::get('Your email address has already been verified. You can now access all features.'),
                            'url' => $request->url(),
                        ],
                    ]);
                }

                if (hash_equals(sha1($user->getEmailForVerification()), (string) $hash)) {

                    if ($user->markEmailAsVerified()) {

                        event(new EmailVerifiedEvent($user->id));

                        return Inertia::render('auth/VerifyEmail', [
                            'alreadyVerified' => false,
                            'meta' => [
                                'title' => Lang::get('Verify email').' - '.$appName,
                                'description' => Lang::get('Your email address has been successfully verified. You can now access all the features.'),
                                'url' => $request->url(),
                            ],
                        ]);
                    }
                }
            }
        }

        return redirect()->intended();
    }

    /**
     * For the sites that have no page of their own to say it
     */
    private function plainPage(User $user, string $hash): View
    {
        $alreadyVerified = $user->hasVerifiedEmail();
        $verified = $alreadyVerified;

        if (! $verified && hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            $verified = $user->markEmailAsVerified();

            event(new EmailVerifiedEvent($user->id));
        }

        return view('creopse::account.verify-email', [
            'title' => __($verified
                ? ($alreadyVerified ? 'creopse::auth.email_already_verified' : 'creopse::auth.email_verified_successfully')
                : 'creopse::auth.email_not_verified'),
            'text' => __($verified
                ? ($alreadyVerified ? 'creopse::auth.email_already_verified_text' : 'creopse::auth.email_verified_successfully_text')
                : 'creopse::auth.email_not_verified_text'),
        ]);
    }
}
