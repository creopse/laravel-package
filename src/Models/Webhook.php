<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An address of another tool, told of what happens on the site.
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property array<int, string> $events
 * @property bool $is_active
 */
class Webhook extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret' => 'encrypted',
        'events' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Webhook $webhook) {
            $webhook->secret ??= self::newSecret();
        });

        // SQLite does not always follow the foreign keys
        static::deleting(fn (Webhook $webhook) => $webhook->deliveries()->delete());
    }

    /**
     * In the form that the libraries of standardwebhooks.com read.
     */
    public static function newSecret(): string
    {
        return 'whsec_'.base64_encode(random_bytes(32));
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /**
     * @return HasOne<WebhookDelivery, $this>
     */
    public function lastDelivery(): HasOne
    {
        return $this->hasOne(WebhookDelivery::class)->latestOfMany();
    }
}
