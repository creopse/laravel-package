<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Mail\NewsletterMail;
use Creopse\Creopse\Models\NewsletterCampaign;
use Creopse\Creopse\Models\NewsletterDelivery;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Models\NewsletterPhone;
use Creopse\Creopse\Models\NewsletterSend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Sends the campaigns, a few seconds at a time: no list is too long for a
 * request, and a send that was cut goes on where it stopped.
 */
class NewsletterSender
{
    /**
     * Failures in a row after which the service itself is taken as down.
     */
    private const MAX_FAILURES = 10;

    /** @var array<string, int> */
    private array $failures = [];

    public function __construct(private readonly SmsSender $sms)
    {
        //
    }

    /**
     * Prepare a message for each recipient who is still subscribed.
     *
     * @param  bool  $onlyMissing  only those that the last launch did not reach
     * @return NewsletterSend|null null when nobody is left
     */
    public function launch(NewsletterCampaign $campaign, bool $onlyMissing = false): ?NewsletterSend
    {
        $recipients = collect($campaign->recipients);

        if ($onlyMissing) {
            $recipients = $campaign->sends()->latest('id')->first()?->deliveries()
                ->whereIn('status', [NewsletterDelivery::FAILED, NewsletterDelivery::STOPPED])
                ->pluck('recipient') ?? collect();
        }

        $recipients = $recipients->filter(fn ($recipient) => is_string($recipient))->unique()->values();

        $deliveries = $this->subscribed(NewsletterEmail::whereNull('unsubscribed_at'), 'email', $recipients)
            ->map(fn ($recipient) => ['type' => NewsletterDelivery::EMAIL, 'recipient' => $recipient])
            ->concat($this->subscribed(NewsletterPhone::query(), 'phone', $recipients)
                ->map(fn ($recipient) => ['type' => NewsletterDelivery::PHONE, 'recipient' => $recipient]));

        if ($deliveries->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($campaign, $deliveries) {
            $send = $campaign->sends()->create();

            foreach ($deliveries->chunk(500) as $chunk) {
                NewsletterDelivery::insert($chunk->map(fn (array $delivery) => [
                    ...$delivery,
                    'newsletter_send_id' => $send->id,
                    'status' => NewsletterDelivery::PENDING,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->values()->all());
            }

            return $send;
        });
    }

    /**
     * Send what waits, for some seconds.
     */
    public function run(int $seconds): void
    {
        // One process at a time is enough. The lock ends by itself if it dies
        Cache::lock('creopse-newsletter', $seconds + 120)->get(fn () => $this->work($seconds));
    }

    private function work(int $seconds): void
    {
        $end = now()->addSeconds($seconds);
        $this->failures = [];

        // Left by a process that died: the message may have gone, so it is
        // not sent again without the user
        NewsletterDelivery::where('status', NewsletterDelivery::SENDING)
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => NewsletterDelivery::FAILED]);

        while (now()->lt($end)) {
            $delivery = NewsletterDelivery::with('send.campaign')
                ->where('status', NewsletterDelivery::PENDING)
                ->orderBy('id')
                ->first();

            if (! $delivery) {
                return;
            }

            // Whoever changes the status first has it: nobody receives the
            // message twice, even without the lock
            $taken = NewsletterDelivery::whereKey($delivery->id)
                ->where('status', NewsletterDelivery::PENDING)
                ->update(['status' => NewsletterDelivery::SENDING]);

            if ($taken) {
                NewsletterDelivery::whereKey($delivery->id)->update(['status' => $this->deliver($delivery)]);
            }
        }
    }

    private function deliver(NewsletterDelivery $delivery): string
    {
        $campaign = $delivery->send?->campaign;

        if (! $campaign) {
            return NewsletterDelivery::SKIPPED;
        }

        try {
            if ($delivery->type === NewsletterDelivery::PHONE) {
                $this->sms->send($delivery->recipient, $campaign->raw_content);
            } else {
                $subscriber = NewsletterEmail::where('email', $delivery->recipient)->whereNull('unsubscribed_at')->first();

                if (! $subscriber) {
                    return NewsletterDelivery::SKIPPED;
                }

                Mail::to($subscriber->email)->send(new NewsletterMail($campaign, self::unsubscribeUrl($subscriber)));
            }
        } catch (Throwable $e) {
            Log::error("Newsletter delivery {$delivery->id} failed: {$e->getMessage()}");
            $this->countFailure($delivery);

            return NewsletterDelivery::FAILED;
        }

        $this->failures[$delivery->type] = 0;

        return NewsletterDelivery::SENT;
    }

    /**
     * When the service does not answer, do not try the whole list: the user
     * sends the rest again once it works.
     */
    private function countFailure(NewsletterDelivery $delivery): void
    {
        $this->failures[$delivery->type] = ($this->failures[$delivery->type] ?? 0) + 1;

        if ($this->failures[$delivery->type] >= self::MAX_FAILURES) {
            NewsletterDelivery::where('newsletter_send_id', $delivery->newsletter_send_id)
                ->where('type', $delivery->type)
                ->where('status', NewsletterDelivery::PENDING)
                ->update(['status' => NewsletterDelivery::FAILED]);
        }
    }

    /**
     * Only the path is signed: the site may answer to several addresses, or
     * stand behind a proxy.
     */
    public static function unsubscribeUrl(NewsletterEmail $subscriber): string
    {
        return rtrim((string) config('app.url'), '/')
            .URL::signedRoute('newsletter.unsubscribe', ['id' => $subscriber->id], absolute: false);
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  Collection<int, string>  $recipients
     * @return Collection<int, string>
     */
    private function subscribed($query, string $column, Collection $recipients): Collection
    {
        return $recipients->chunk(500)
            ->flatMap(fn (Collection $chunk) => (clone $query)->whereIn($column, $chunk->all())->pluck($column))
            ->values();
    }
}
