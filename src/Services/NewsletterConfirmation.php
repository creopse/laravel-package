<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Notifications\ConfirmNewsletterEmail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Asks the owner of an address whether they want the newsletter: anyone can
 * type the address of someone else in the form of the site.
 */
class NewsletterConfirmation
{
    public const VALID_DAYS = 7;

    /**
     * The form must not serve to fill the mailbox of someone.
     */
    private const MAX_PER_DAY = 3;

    /**
     * Without a mail server the link would never arrive, and nobody could
     * subscribe.
     */
    public static function isRequired(): bool
    {
        return MailSettings::configured() && AppSetting::isOn(AppSetting::CONFIRM_NEWSLETTER, true);
    }

    /**
     * Send the link once the visitor has their answer: the time it takes would
     * tell them whether the address is already subscribed.
     */
    public static function ask(NewsletterEmail $subscriber, string $locale): void
    {
        $limit = 'creopse-newsletter-confirmation:'.$subscriber->id;

        if (RateLimiter::tooManyAttempts($limit, self::MAX_PER_DAY)) {
            return;
        }

        RateLimiter::hit($limit, 86400);
        $subscriber->update(['confirmation_sent_at' => now()]);

        $email = $subscriber->email;
        $url = self::url($subscriber);

        dispatch(function () use ($email, $url, $locale, $limit) {
            try {
                Notification::route('mail', $email)->notifyNow((new ConfirmNewsletterEmail($url))->locale($locale));
            } catch (Throwable $e) {
                Log::error("Newsletter confirmation not sent: {$e->getMessage()}");

                // They can ask for it again at once
                RateLimiter::clear($limit);
            }
        })->afterResponse();
    }

    /**
     * Only the path is signed: the site may answer to several addresses, or
     * stand behind a proxy.
     */
    public static function url(NewsletterEmail $subscriber): string
    {
        return rtrim((string) config('app.url'), '/').URL::temporarySignedRoute(
            'newsletter.confirm',
            now()->addDays(self::VALID_DAYS),
            ['id' => $subscriber->id, 'hash' => self::hash($subscriber->email)],
            absolute: false,
        );
    }

    /**
     * @return bool false when the address was changed or removed since
     */
    public static function confirm(int $id, string $hash): bool
    {
        $subscriber = NewsletterEmail::find($id);

        if (! $subscriber || ! hash_equals(self::hash($subscriber->email), $hash)) {
            return false;
        }

        // An old link must not bring back someone who left since
        if ($subscriber->confirmation_sent_at) {
            $subscriber->update(['confirmation_sent_at' => null, 'confirmed_at' => now(), 'unsubscribed_at' => null]);
        }

        return $subscriber->unsubscribed_at === null;
    }

    private static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower($email));
    }
}
