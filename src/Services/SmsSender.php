<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\AppInformation;
use RuntimeException;
use Twilio\Rest\Client;

class SmsSender
{
    private ?Client $client = null;

    public function send(string $to, string $text): void
    {
        $from = $this->from();

        if (! $from || ! config('services.twilio.sid') || ! config('services.twilio.token')) {
            throw new RuntimeException('Twilio, or the phone number that sends the messages, is not configured');
        }

        $this->client ??= new Client(config('services.twilio.sid'), config('services.twilio.token'));

        $this->client->messages->create($to, ['from' => $from, 'body' => strip_tags($text)]);
    }

    /**
     * The first phone number of the site, unless Twilio has its own.
     */
    private function from(): ?string
    {
        $phones = (string) (config('services.twilio.from') ?: AppInformation::where('key', 'phone')->value('value'));

        return preg_replace('/\s+/', '', explode(',', $phones)[0]) ?: null;
    }
}
