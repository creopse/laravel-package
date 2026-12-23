<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Helpers\EnvFile;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The mail server of the site. Until there is one, the e-mails are only
 * written in the log: nobody receives the password links nor the codes.
 */
class MailSettings
{
    private const TEST_MAILER = 'creopse_test';

    private const TIMEOUT = 10;

    public static function configured(): bool
    {
        $mailer = config('mail.default');

        // The failover of Creopse ends in the log: it is worth its first mailer
        if (config("mail.mailers.{$mailer}.transport") === 'failover') {
            $mailer = config("mail.mailers.{$mailer}.mailers.0");
        }

        $transport = config("mail.mailers.{$mailer}.transport");

        return ! in_array($transport, [null, 'log', 'array'], true)
            && ($transport !== 'smtp' || filled(config("mail.mailers.{$mailer}.host")));
    }

    /**
     * The password never leaves the server
     *
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $smtp = config('mail.default') === 'smtp';

        return [
            'configured' => self::configured(),
            // Another service (Mailgun, SES...) is set in the .env file
            'mailer' => config('mail.default'),
            'host' => $smtp ? config('mail.mailers.smtp.host') : null,
            'port' => $smtp ? (int) config('mail.mailers.smtp.port') : null,
            'username' => $smtp ? config('mail.mailers.smtp.username') : null,
            'has_password' => $smtp && filled(config('mail.mailers.smtp.password')),
            'from_address' => $smtp ? config('mail.from.address') : null,
            'from_name' => $smtp ? config('mail.from.name') : null,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.:_-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required', 'email', 'regex:/^[^\r\n]*$/', 'max:255'],
            'from_name' => ['required', 'string', 'max:255', 'regex:/^[^\r\n]*$/'],
        ];
    }

    /**
     * Send a message with settings that are not saved yet
     *
     * @param  array<string, mixed>  $settings
     */
    public static function test(array $settings, string $to, ?string $locale = null): void
    {
        config(['mail.mailers.'.self::TEST_MAILER => [
            'transport' => 'smtp',
            'host' => $settings['host'],
            'port' => (int) $settings['port'],
            'username' => $settings['username'] ?? null,
            'password' => self::password($settings),
            'timeout' => self::TIMEOUT,
        ]]);

        Mail::purge(self::TEST_MAILER);

        Mail::mailer(self::TEST_MAILER)->raw(
            __('creopse::mail.test.text', ['name' => $settings['from_name']], $locale),
            fn (Message $message) => $message
                ->to($to)
                ->from($settings['from_address'], $settings['from_name'])
                ->subject(__('creopse::mail.test.subject', ['name' => $settings['from_name']], $locale))
        );
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function save(array $settings): void
    {
        $values = [
            'MAIL_MAILER' => 'smtp',
            'MAIL_HOST' => $settings['host'],
            'MAIL_PORT' => (int) $settings['port'],
            'MAIL_USERNAME' => $settings['username'] ?? '',
            'MAIL_PASSWORD' => self::password($settings) ?? '',
            // Told by the port: 465 is encrypted from the start, the others as
            // soon as the server offers it
            'MAIL_SCHEME' => '',
            'MAIL_FROM_ADDRESS' => $settings['from_address'],
            'MAIL_FROM_NAME' => $settings['from_name'],
        ];

        // Answers went to the address of the example file
        if (Str::contains((string) config('mail.reply_to.address'), '@example.')) {
            $values['MAIL_REPLY_TO_ADDRESS'] = $settings['from_address'];
            $values['MAIL_REPLY_TO_NAME'] = $settings['from_name'];
        }

        // It would win over all of the above
        if (filled(config('mail.mailers.smtp.url'))) {
            $values['MAIL_URL'] = '';
        }

        EnvFile::set($values);
    }

    public static function reason(Throwable $error): ResponseErrorCode
    {
        $message = $error->getMessage();

        return match (true) {
            str_contains($message, 'Connection could not be established'),
            str_contains($message, 'timed out') => ResponseErrorCode::MAIL_UNREACHABLE,
            str_contains($message, 'authenticate'),
            in_array($error->getCode(), [530, 534, 535], true) => ResponseErrorCode::MAIL_ACCESS_DENIED,
            default => ResponseErrorCode::MAIL_REFUSED,
        };
    }

    /**
     * An empty password keeps the saved one, for the same server and account
     * only: it must not be sent to another one.
     *
     * @param  array<string, mixed>  $settings
     */
    private static function password(array $settings): ?string
    {
        if (filled($settings['password'] ?? null)) {
            return $settings['password'];
        }

        $isSame = $settings['host'] === config('mail.mailers.smtp.host')
            && (int) $settings['port'] === (int) config('mail.mailers.smtp.port')
            && filled($settings['username'] ?? null)
            && $settings['username'] === config('mail.mailers.smtp.username');

        return $isSame ? config('mail.mailers.smtp.password') : null;
    }
}
