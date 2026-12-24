<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Creopse\Creopse\Services\NewsletterConfirmation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * @property int $id
 * @property string $email
 * @property CarbonInterface|null $confirmation_sent_at set while the address waits to be confirmed
 * @property CarbonInterface|null $confirmed_at null for an address that was never asked
 * @property CarbonInterface|null $unsubscribed_at
 */
class NewsletterEmail extends Model
{
    use HasFactory, Prunable;

    protected $guarded = [];

    protected $casts = [
        'confirmation_sent_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
    ];

    /**
     * Those who receive the campaigns.
     *
     * @param  Builder<NewsletterEmail>  $query
     */
    public function scopeSubscribed(Builder $query): void
    {
        $query->whereNull('unsubscribed_at')->whereNull('confirmation_sent_at');
    }

    public function isSubscribed(): bool
    {
        return ! $this->unsubscribed_at && ! $this->confirmation_sent_at;
    }

    /**
     * Nobody confirmed these addresses, and their link no longer works: there
     * is no reason to keep them.
     *
     * @return Builder<NewsletterEmail>
     */
    public function prunable(): Builder
    {
        return static::whereNull('unsubscribed_at')
            ->where('confirmation_sent_at', '<', now()->subDays(NewsletterConfirmation::VALID_DAYS));
    }
}
