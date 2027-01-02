<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Helpers\PlainText;
use Creopse\Creopse\Models\Form;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;

/**
 * The answer that a form sends by itself to the visitor.
 */
class FormReply extends Notification
{
    public function __construct(private readonly Form $form) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = Form::textOf($this->form->setting('reply_subject')) ?: Form::textOf($this->form->title);
        $recipient = ((array) $this->form->setting('recipients'))[0] ?? null;

        return (new MailMessage)
            ->subject($subject)
            ->greeting($subject)
            ->line(new HtmlString(PlainText::toMail(Form::textOf($this->form->setting('reply_message')))))
            ->when($recipient, fn (MailMessage $mail) => $mail->withSymfonyMessage(fn (Email $sent) => $sent->replyTo($recipient)));
    }
}
