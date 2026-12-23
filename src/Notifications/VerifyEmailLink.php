<?php

namespace Creopse\Creopse\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;

/**
 * The e-mail of Laravel, with a subject in the language of the account: the
 * one of Laravel changes with its versions, before its translations do.
 */
class VerifyEmailLink extends VerifyEmail
{
    protected function buildMailMessage($url)
    {
        return parent::buildMailMessage($url)->subject(__('creopse::mail.verify_email.subject'));
    }
}
