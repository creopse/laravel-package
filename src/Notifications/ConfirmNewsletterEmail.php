<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Services\NewsletterConfirmation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmNewsletterEmail extends Notification
{
    public function __construct(public readonly string $url)
    {
        //
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = AppInformation::where('key', 'name')->value('value') ?: config('app.name');

        return (new MailMessage)
            ->subject(__('creopse::newsletter.confirmation.subject', ['name' => $name]))
            ->line(__('creopse::newsletter.confirmation.intro', ['name' => $name]))
            ->action(__('creopse::newsletter.confirmation.action'), $this->url)
            ->line(__('creopse::newsletter.confirmation.validity', ['days' => NewsletterConfirmation::VALID_DAYS]))
            ->line(__('creopse::newsletter.confirmation.warning'));
    }
}
