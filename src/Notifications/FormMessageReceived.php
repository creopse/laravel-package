<?php

namespace Creopse\Creopse\Notifications;

use Creopse\Creopse\Enums\NotificationSource;
use Creopse\Creopse\Helpers\AdminUrl;
use Creopse\Creopse\Helpers\PlainText;
use Creopse\Creopse\Models\Form;
use Creopse\Creopse\Models\FormMessage;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;

class FormMessageReceived extends Notification
{
    public function __construct(private readonly FormMessage $message, private readonly bool $mailsAccounts = true) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        $wantsMails = ($notifiable->preferences['email_notif_enabled'] ?? null) === 1;

        return $this->mailsAccounts && $notifiable->email && $wantsMails ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting($this->title());

        foreach ($this->message->lines() as ['label' => $label, 'text' => $text]) {
            if ($text !== '') {
                $mail->line(new HtmlString('<strong>'.PlainText::toMail($label).'</strong><br>'.PlainText::toMail($text)));
            }
        }

        // Answering the mail answers the visitor
        if ($email = $this->message->email()) {
            // In place of the address of the site, set for all the mails
            $mail->withSymfonyMessage(fn (Email $sent) => $sent->replyTo($email));
        }

        return $mail->action(__('creopse::forms.see_message'), AdminUrl::to($this->target()));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'content' => __('creopse::forms.received_content'),
            'params' => [],
            'triggeredBy' => 'user',
            'source' => NotificationSource::SYSTEM->value,
            'target' => '/'.$this->target(),
            'removable' => true,
        ];
    }

    private function title(): string
    {
        return __('creopse::forms.received_title', ['form' => Form::textOf($this->message->form->title)]);
    }

    private function target(): string
    {
        return "forms?message={$this->message->id}";
    }
}
