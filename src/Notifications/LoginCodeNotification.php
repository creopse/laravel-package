<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Services\LoginCodes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Never queued: the person waits for the code in front of the sign-in page.
 */
class LoginCodeNotification extends Notification
{
    public function __construct(public readonly string $code)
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
            ->subject(__('creopse::auth.login_code.subject', ['name' => $name]))
            ->line(__('creopse::auth.login_code.intro', ['name' => $name]))
            ->line('**'.$this->code.'**')
            ->line(__('creopse::auth.login_code.validity', ['minutes' => LoginCodes::VALID_MINUTES]))
            ->line(__('creopse::auth.login_code.warning'));
    }
}
