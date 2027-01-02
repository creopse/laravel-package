<?php

namespace Creopse\Creopse\Services\Webhooks;

use Closure;
use Creopse\Creopse\Enums\WebhookStatus;
use Creopse\Creopse\Jobs\SendWebhook;
use Creopse\Creopse\Models\Webhook;
use Creopse\Creopse\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells other tools what happens on the site, following standardwebhooks.com.
 */
class Webhooks
{
    /** Sent by the button of the panel */
    public const TEST = 'webhook.test';

    public const EVENTS = [
        'form.message',
        'article.created', 'article.updated', 'article.published', 'article.unpublished', 'article.deleted',
        'page.created', 'page.updated', 'page.deleted',
        'item.created', 'item.updated', 'item.published', 'item.unpublished', 'item.deleted',
        'comment.created',
        'user.registered',
    ];

    /** How many seconds to wait after each failure: about 15 hours in all */
    private const WAITS = [60, 300, 1800, 7200, 43200];

    /** Longer than an attempt can last: what was cut is then taken again */
    private const CLAIM = 120;

    private const KEPT_RESPONSE = 1000;

    public function __construct(private readonly PublicAddress $addresses) {}

    /**
     * Prepares a message for each webhook that follows the event. A site must
     * go on working when this fails.
     *
     * @param  Closure(): (array<string, mixed>|null)  $data
     */
    public function tell(string $event, Closure $data, ?Model $about = null): void
    {
        rescue(function () use ($event, $data, $about) {
            $webhooks = $this->following($event);
            $content = $webhooks->isEmpty() ? null : $data();

            if ($content === null) {
                return;
            }

            foreach ($webhooks as $webhook) {
                $this->sendSoon($this->prepare($webhook, $event, $content, $about));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function prepare(Webhook $webhook, string $event, array $data, ?Model $about = null): WebhookDelivery
    {
        return $webhook->deliveries()->create([
            'uuid' => (string) Str::uuid(),
            'event' => $event,
            'subject' => $about ? WebhookDelivery::subjectOf($about) : null,
            'body' => json_encode(
                ['type' => $event, 'timestamp' => now()->toIso8601ZuluString(), 'data' => $data ?: (object) []],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
            ),
            'status' => WebhookStatus::PENDING,
            'next_attempt_at' => now(),
        ]);
    }

    /**
     * Without a queue, the visitor gets the page before the message is sent.
     */
    private function sendSoon(WebhookDelivery $delivery): void
    {
        config('queue.default') === 'sync'
            ? SendWebhook::dispatchAfterResponse($delivery->id)
            : SendWebhook::dispatch($delivery->id)->afterCommit();
    }

    /**
     * What is due: the next attempts, and what a stopped server left.
     */
    public function sendDue(int $seconds): void
    {
        $end = now()->addSeconds($seconds);

        $due = WebhookDelivery::where('status', WebhookStatus::PENDING)
            ->where('next_attempt_at', '<=', now())
            ->whereHas('webhook', fn ($webhook) => $webhook->where('is_active', true))
            ->orderBy('next_attempt_at')
            ->limit(500)
            ->pluck('id');

        foreach ($due as $id) {
            if (now()->gte($end)) {
                return;
            }

            $this->attempt($id);
        }
    }

    /**
     * Sends a message, unless another process has it.
     */
    public function attempt(int $id): ?WebhookDelivery
    {
        $isMine = WebhookDelivery::whereKey($id)
            ->where('status', WebhookStatus::PENDING)
            ->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addSeconds(self::CLAIM)]);

        $delivery = $isMine ? WebhookDelivery::with('webhook')->find($id) : null;

        // One that was turned off since keeps its messages for when it is back
        if (! $delivery || (! $delivery->webhook->is_active && $delivery->event !== self::TEST)) {
            return null;
        }

        [$isReceived, $code, $response] = $this->post($delivery);
        $wait = self::WAITS[$delivery->attempts] ?? null;
        // A test and a message sent again by hand are not insisted on
        $isOver = $wait === null || $delivery->event === self::TEST;

        $delivery->update([
            'attempts' => $delivery->attempts + 1,
            'response_code' => $code,
            'response' => $response,
            'status' => match (true) {
                $isReceived => WebhookStatus::DELIVERED,
                $isOver => WebhookStatus::FAILED,
                default => WebhookStatus::PENDING,
            },
            'next_attempt_at' => $isReceived || $isOver ? null : now()->addSeconds($wait),
        ]);

        return $delivery;
    }

    /**
     * Sends a message again at once, whatever became of it.
     */
    public function resend(WebhookDelivery $delivery): WebhookDelivery
    {
        // The last attempt again: when it fails, it stays so
        $delivery->update([
            'status' => WebhookStatus::PENDING,
            'attempts' => max($delivery->attempts, count(self::WAITS)),
            'next_attempt_at' => now(),
        ]);

        return $this->attempt($delivery->id) ?? $delivery->refresh();
    }

    /**
     * @return array{bool, int|null, string}
     */
    private function post(WebhookDelivery $delivery): array
    {
        try {
            $time = now()->timestamp;
            $answer = Http::withOptions(['curl' => $this->addresses->curlOptions($delivery->webhook->url)])
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(10)
                ->withUserAgent('Creopse-Webhooks')
                ->withHeaders([
                    'webhook-id' => $delivery->uuid,
                    'webhook-timestamp' => (string) $time,
                    'webhook-signature' => $this->sign($delivery, $time),
                ])
                ->withBody($delivery->body, 'application/json')
                ->post($delivery->webhook->url);

            $text = mb_scrub(substr($answer->body(), 0, self::KEPT_RESPONSE * 4));

            return [$answer->successful(), $answer->status(), mb_substr($text, 0, self::KEPT_RESPONSE)];
        } catch (Throwable $problem) {
            return [false, null, mb_substr($problem->getMessage(), 0, self::KEPT_RESPONSE)];
        }
    }

    private function sign(WebhookDelivery $delivery, int $time): string
    {
        $key = (string) base64_decode(Str::after($delivery->webhook->secret, 'whsec_'));

        return 'v1,'.base64_encode(hash_hmac('sha256', "{$delivery->uuid}.{$time}.{$delivery->body}", $key, true));
    }

    /**
     * @return Collection<int, Webhook>
     */
    private function following(string $event): Collection
    {
        // A site being installed or updated has no table yet
        if (! once(fn () => Schema::hasTable('webhooks'))) {
            return new Collection;
        }

        return Webhook::where('is_active', true)->get()
            ->filter(fn (Webhook $webhook) => in_array($event, $webhook->events, true))
            ->values();
    }
}
