<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'history' => 'array',
    ];

    /**
     * Versions 0.3 to 0.6 saved `{"0": "a@b.c", "*": ["a@b.c"]}` and not a list
     *
     * @return Attribute<array<int, string>, array<int, string>>
     */
    protected function recipients(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => array_values(array_filter((array) json_decode($value ?? '', true), 'is_string')),
            set: fn (array $value) => json_encode(array_values($value)),
        );
    }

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
