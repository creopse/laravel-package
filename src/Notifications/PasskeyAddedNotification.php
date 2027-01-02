<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Models\AppInformation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasskeyAddedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $passkey)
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
            ->subject(__('creopse::auth.passkey_added.subject', ['name' => $name]))
            ->line(__('creopse::auth.passkey_added.intro', ['name' => $name, 'passkey' => $this->passkey]))
            ->line(__('creopse::auth.passkey_added.warning'));
    }
}
