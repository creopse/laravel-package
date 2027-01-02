<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\Auth\AccountController;
use Creopse\Creopse\Http\Controllers\Auth\AuthenticatorController;
use Creopse\Creopse\Http\Controllers\Auth\EmailChangeController;
use Creopse\Creopse\Http\Controllers\Auth\EmailVerificationController;
use Creopse\Creopse\Http\Controllers\Auth\LoginCodeController;
use Creopse\Creopse\Http\Controllers\Auth\LoginController;
use Creopse\Creopse\Http\Controllers\Auth\LogoutController;
use Creopse\Creopse\Http\Controllers\Auth\PasskeyController;
use Creopse\Creopse\Http\Controllers\Auth\PasswordResetController;
use Creopse\Creopse\Http\Controllers\Auth\ProviderController;
use Creopse\Creopse\Http\Controllers\Auth\RegistrationController;
use Creopse\Creopse\Http\Controllers\Auth\TokenController;
use Creopse\Creopse\Http\Controllers\Auth\TwoFactorController;
use Creopse\Creopse\Http\Controllers\Auth\UsernameChangeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Auth Routes
|--------------------------------------------------------------------------
*/

Route::prefix('/auth')->group(function () {
    // SEC-12: these unauthenticated, credential/identity-sensitive endpoints
    // used to rely solely on the app-wide API rate limit (60-600 req/min per
    // IP, shared with all other traffic), which is far too loose to slow
    // down brute-force/credential-stuffing or registration/reset-email spam.
    //
    // Each one counts its own requests (the last word): without it, the routes
    // share one count per address, and wrong passwords would also block
    // "forgot password".
    Route::post('/login', LoginController::class)
        ->middleware('throttle:5,1,login')
        ->name('login');

    Route::post('/login/code', [LoginCodeController::class, 'verify'])
        ->middleware('throttle:10,1,login-code')
        ->name('login.code');

    Route::post('/login/code/resend', [LoginCodeController::class, 'resend'])
        ->middleware('throttle:5,1,login-code-resend')
        ->name('login.code.resend');

    Route::post('/passkeys/login/options', [PasskeyController::class, 'loginOptions'])
        ->middleware('throttle:30,1,passkey-options')
        ->name('passkeys.login.options');

    Route::post('/passkeys/login', [PasskeyController::class, 'login'])
        ->middleware('throttle:10,1,passkey-login')
        ->name('passkeys.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/passkeys', [PasskeyController::class, 'index'])->name('passkeys.index');
        Route::put('/passkeys/{id}', [PasskeyController::class, 'update'])->whereNumber('id')->name('passkeys.update');
        Route::delete('/passkeys/{id}', [PasskeyController::class, 'destroy'])->whereNumber('id')->name('passkeys.destroy');

        Route::middleware('throttle:10,1,passkey-add')->group(function () {
            Route::post('/passkeys/options', [PasskeyController::class, 'options'])->name('passkeys.options');
            Route::post('/passkeys', [PasskeyController::class, 'store'])->name('passkeys.store');
        });

        Route::get('/authenticator', [AuthenticatorController::class, 'show'])->name('authenticator.show');

        Route::middleware('throttle:10,1,authenticator')->group(function () {
            Route::post('/authenticator/start', [AuthenticatorController::class, 'start'])->name('authenticator.start');
            Route::post('/authenticator', [AuthenticatorController::class, 'store'])->name('authenticator.store');
            Route::post('/authenticator/recovery-codes', [AuthenticatorController::class, 'renewCodes'])->name('authenticator.recovery-codes');
            Route::post('/authenticator/remove', [AuthenticatorController::class, 'destroy'])->name('authenticator.destroy');
        });

        Route::get('/trusted-devices', [TwoFactorController::class, 'devices'])->name('trusted-devices.index');
        Route::delete('/trusted-devices/{id}', [TwoFactorController::class, 'forgetDevice'])
            ->whereNumber('id')
            ->name('trusted-devices.destroy');

        Route::middleware(['permission:'.PermissionList::MANAGE_APP_SETTINGS->value, 'throttle:10,1,two-factor'])->group(function () {
            Route::post('/two-factor/send-code', [TwoFactorController::class, 'sendCode'])->name('two-factor.send-code');
            Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
            Route::post('/two-factor/disable', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
        });
    });

    Route::post('/register', [RegistrationController::class, 'registerUser'])
        ->middleware('throttle:5,1,register')
        ->name('register');

    Route::post('/google', [ProviderController::class, 'authWithGoogle'])
        ->middleware('throttle:5,1,google')
        ->name('provider.google');

    Route::post('/apple', [ProviderController::class, 'authWithApple'])
        ->middleware('throttle:5,1,apple')
        ->name('provider.apple');

    Route::post('/phone', [ProviderController::class, 'authWithPhone'])
        ->middleware('throttle:5,1,phone')
        ->name('provider.phone');

    Route::post('/phone/verify', [ProviderController::class, 'verifyPhoneAuth'])
        ->middleware('throttle:5,1,phone-verify')
        ->name('provider.phone.verify');

    Route::post('/profile', [RegistrationController::class, 'registerProfile'])
        ->middleware('auth:sanctum')
        ->name('profile.register');

    Route::put('/profile/{id}', [RegistrationController::class, 'updateProfile'])
        ->middleware('auth:sanctum')
        ->name('profile.update');

    Route::post('/send-password-link', [PasswordResetController::class, 'send'])
        ->middleware('throttle:5,1,password-link')
        ->name('password.send.link');

    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1,password-reset')
        ->name('password.reset.link');

    Route::post('/edit-password', [PasswordResetController::class, 'edit'])
        ->middleware('auth:sanctum')
        ->name('password.edit');

    Route::post('/edit-email', EmailChangeController::class)
        ->middleware('auth:sanctum')
        ->name('email.edit');

    Route::post('/edit-username', UsernameChangeController::class)
        ->middleware('auth:sanctum')
        ->name('username.edit');

    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['auth:sanctum', 'throttle:6,1,verify-email'])
        ->name('verification.verify.email');

    Route::get('/send-verification-email', [EmailVerificationController::class, 'send'])
        ->middleware(['auth:sanctum', 'throttle:6,1,send-verification-email'])
        ->name('verification.send.email');

    Route::get('/logout/{guard?}', LogoutController::class)
        ->whereIn('guard', ['web', 'admin'])
        ->middleware('auth:sanctum')
        ->name('logout');

    Route::get('/disable-account', [AccountController::class, 'disableAccount'])
        ->middleware('auth:sanctum')
        ->name('disable-account');

    Route::name('tokens.')->prefix('/tokens')->group(function () {
        Route::get('/{name}', [TokenController::class, 'index'])
            ->middleware('auth:sanctum')
            ->name('index');

        Route::get('/create/{name}', [TokenController::class, 'create'])
            ->middleware('auth:sanctum')
            ->name('create');

        Route::post('/revoke/{id}', [TokenController::class, 'revoke'])
            ->middleware('auth:sanctum')
            ->name('revoke');
    });
});
