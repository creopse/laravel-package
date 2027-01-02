<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Creopse\Creopse\Enums\WebhookStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message sent, or to send, to a webhook.
 *
 * @property int $id
 * @property int $webhook_id
 * @property string $uuid
 * @property string $event
 * @property string|null $subject
 * @property string $body
 * @property WebhookStatus $status
 * @property int $attempts
 * @property int|null $response_code
 * @property string|null $response
 * @property CarbonInterface|null $next_attempt_at
 * @property CarbonInterface|null $created_at
 * @property Webhook $webhook
 */
class WebhookDelivery extends Model
{
    use MassPrunable;

    protected $guarded = [];

    protected $casts = [
        'status' => WebhookStatus::class,
        'attempts' => 'integer',
        'response_code' => 'integer',
        'next_attempt_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Webhook, $this>
     */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    public static function subjectOf(Model $about): string
    {
        return $about->getTable().':'.$about->getKey();
    }

    /**
     * It can hold personal data: kept long enough to look into a problem.
     *
     * @return Builder<WebhookDelivery>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(max(1, (int) config('creopse.webhooks.keep_days', 15))));
    }
}
