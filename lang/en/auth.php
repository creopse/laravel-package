<?php

declare(strict_types=1);

return [
    'confirm_password' => 'Confirm password',
    'email_address' => 'Email address',
    'email_already_verified' => 'Email already verified',
    'email_already_verified_text' => 'Your email address has already been verified. You can now access all features.',
    'email_change' => 'Change your email address',
    'email_changed_successfully' => 'The email address of your account has been successfully changed.',
    'email_changed_notice' => 'The email address of your account has been changed to :email. If you did not make this change, contact the site administrator right away.',
    'email_verification' => 'Email verification',
    'email_verified_successfully' => 'Email successfully verified',
    'email_verified_successfully_text' => 'Your email address has been successfully verified. You can now access all the features.',
    'authenticator_added' => [
        'subject' => 'An authenticator app protects your :name account',
        'intro' => 'Signing in to your account on :name now asks for a code from your app, in addition to the password.',
        'warning' => 'If this was not you, tell the administrator of the site at once.',
    ],
    'authenticator_removed' => [
        'subject' => 'The authenticator app was removed from your :name account',
        'intro' => 'Signing in to your account on :name no longer asks for a code from your app.',
        'warning' => 'If this was not you, change your password and tell the administrator of the site.',
    ],
    'authenticator_recovery_used' => [
        'subject' => 'A recovery code was used for your :name account',
        'intro' => 'Someone signed in to your account on :name with a recovery code. Codes left: :left.',
        'warning' => 'If this was not you, change your password and your recovery codes.',
    ],
    'back_to_site' => 'Back to the site',
    'email_not_verified' => 'Email not verified',
    'email_not_verified_text' => 'This link no longer matches your address. Ask for a new one from your account.',
    'failed' => 'These credentials do not match our records.',
    'login_code' => [
        'subject' => 'Your sign-in code for :name',
        'intro' => 'Here is the code to sign in to :name:',
        'validity' => 'It is valid for :minutes minutes and can be used once.',
        'warning' => 'If you are not trying to sign in, someone knows your password: change it, and do not give this code to anyone.',
    ],
    'new_password' => 'New password',
    'passkey_added' => [
        'subject' => 'A passkey was added to your :name account',
        'intro' => 'The passkey ":passkey" can now sign in to your account on :name, without a password.',
        'warning' => 'If this was not you, remove it in your account information and change your password.',
    ],
    'password' => 'The password is incorrect.',
    'password_reset' => 'Password reset',
    'password_reset_done' => 'Your password has been changed. You can sign in.',
    'reset_password' => 'Reset password',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
];
