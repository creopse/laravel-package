<?php

namespace Creopse\Creopse\Mail;

use Creopse\Creopse\Models\NewsletterCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class NewsletterMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string|null  $unsubscribeUrl  null for a test, which no subscriber receives
     */
    public function __construct(
        public readonly NewsletterCampaign $campaign,
        public readonly ?string $unsubscribeUrl = null,
    ) {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->campaign->subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'creopse::emails.newsletter',
            text: 'creopse::emails.newsletter-text',
            with: [
                'html' => self::prepare($this->campaign->content),
                'text' => $this->campaign->raw_content,
            ],
        );
    }

    /**
     * The mail services show their own unsubscribe button with these headers,
     * and ask for them from those who send many messages.
     */
    public function headers(): Headers
    {
        return new Headers(text: $this->unsubscribeUrl ? [
            'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ] : []);
    }

    /**
     * Make the content of the editor ready for an e-mail.
     */
    private static function prepare(string $html): string
    {
        // Out of the site, an address needs its domain
        $html = preg_replace_callback(
            '~(\s(?:src|href)=["\'])/(?!/)~i',
            fn (array $match) => $match[1].rtrim((string) config('app.url'), '/').'/',
            $html
        );

        // On one line and in a block, so that nothing in it is read as Markdown
        return '<div>'.str_replace(["\r\n", "\n", "\r"], '&#10;', (string) $html).'</div>';
    }
}
