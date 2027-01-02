<?php

namespace Creopse\Creopse\Listeners;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Events\Content\FormMessageEvent;
use Creopse\Creopse\Models\FormMessage;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\FormMessageReceived;
use Creopse\Creopse\Notifications\FormReply;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Tells those who answer the messages, and answers the visitor when the form
 * says so.
 */
class TellFormMessage implements ShouldQueue
{
    public function handle(FormMessageEvent $event): void
    {
        $message = FormMessage::with('form')->find($event->messageId);

        if (! $message) {
            return;
        }

        $recipients = array_values(array_filter((array) $message->form->setting('recipients')));
        $readers = User::whereHasAdminProfile()->get()->filter(fn (User $user) => $user->can(PermissionList::MANAGE_FORM_MESSAGES->value));

        // The addresses of the form replace those of the accounts
        Notification::send($readers, new FormMessageReceived($message, $recipients === []));

        foreach ($recipients as $address) {
            rescue(fn () => Notification::route('mail', $address)->notify(new FormMessageReceived($message)));
        }

        $this->reply($message);
    }

    private function reply(FormMessage $message): void
    {
        $address = $message->email();

        if (! $address || ! $message->form->setting('reply_enabled') || blank($message->form->setting('reply_message'))) {
            return;
        }

        // Anyone can write the address of someone else: it gets one answer per
        // hour, which never holds what was sent
        $key = 'creopse-form-reply:'.sha1($message->form_id.mb_strtolower($address));

        RateLimiter::attempt($key, 1, fn () => rescue(
            fn () => Notification::route('mail', $address)->notify((new FormReply($message->form))->locale((string) $message->locale))
        ), 3600);
    }
}
