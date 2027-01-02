<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Models\AppInformation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The app was added or removed, or a recovery code was used.
 */
class AuthenticatorNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $change, public readonly int $left = 0)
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
        $texts = "creopse::auth.authenticator_{$this->change}";

        return (new MailMessage)
            ->subject(__("{$texts}.subject", ['name' => $name]))
            ->line(__("{$texts}.intro", ['name' => $name, 'left' => $this->left]))
            ->line(__("{$texts}.warning"));
    }
}
