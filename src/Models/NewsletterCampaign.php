<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string $subject
 * @property string $content
 * @property string $raw_content
 * @property array<int, string> $recipients
 * @property array<int, array<string, string>>|null $history the launches made before version 0.3
 */
class NewsletterCampaign extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'recipients' => 'array',
        'history' => 'array',
    ];

    /**
     * @return HasMany<NewsletterSend, $this>
     */
    public function sends(): HasMany
    {
        return $this->hasMany(NewsletterSend::class);
    }

    public function isSending(): bool
    {
        return $this->sends()
            ->whereHas('deliveries', fn ($query) => $query->whereIn('status', NewsletterDelivery::UNFINISHED))
            ->exists();
    }

    /**
     * Load the launches with their progress, the last one first.
     */
    public function loadProgress(): static
    {
        return $this->load(['sends' => fn ($query) => $query->withProgress()->latest('id')]);
    }
}
