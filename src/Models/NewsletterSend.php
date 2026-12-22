<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One launch of a campaign.
 *
 * @property int $id
 * @property int $newsletter_campaign_id
 * @property-read NewsletterCampaign|null $campaign
 */
class NewsletterSend extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsTo<NewsletterCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(NewsletterCampaign::class, 'newsletter_campaign_id');
    }

    /**
     * @return HasMany<NewsletterDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NewsletterDelivery::class);
    }

    /**
     * Count the deliveries by what became of them.
     *
     * @param  Builder<NewsletterSend>  $query
     */
    public function scopeWithProgress(Builder $query): void
    {
        $query->withCount([
            'deliveries as total',
            'deliveries as sent' => fn ($query) => $query->where('status', NewsletterDelivery::SENT),
            'deliveries as failed' => fn ($query) => $query->where('status', NewsletterDelivery::FAILED),
            'deliveries as stopped' => fn ($query) => $query->where('status', NewsletterDelivery::STOPPED),
            'deliveries as pending' => fn ($query) => $query->whereIn('status', NewsletterDelivery::UNFINISHED),
        ]);
    }
}
