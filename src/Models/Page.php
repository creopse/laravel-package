<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Helpers\Functions;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property array{title: string|null, description: string|null, image: string|null, noindex?: true}|null $seo
 * @property PageSection $pivot Only when read through the other model
 */
class Page extends Model
{
    use HasFactory, HasSlug;

    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'sections_order' => 'array',
        'sections_disabled' => 'array',
    ];

    /**
     * The relationships that should always be loaded.
     *
     * @var list<string>
     */
    protected $with = ['sections'];

    /**
     * @return BelongsToMany<Section, $this, PageSection>
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class)
            ->using(PageSection::class)
            ->withPivot(['data_source_page_id', 'data_source_link_id', 'link_id', 'link_title'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Permalink, $this>
     */
    public function permalinks(): HasMany
    {
        return $this->hasMany(Permalink::class, 'page_id');
    }

    /**
     * What the search engines and the social networks show of the page. A value
     * left empty is null, and so is the whole when nothing is set.
     *
     * @return Attribute<array<string, string|true|null>|null, array<string, mixed>|null>
     */
    protected function seo(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : json_decode($value, true),
            set: function (?array $value) {
                $seo = [];

                foreach (['title', 'description', 'image'] as $key) {
                    $text = trim((string) ($value[$key] ?? ''));
                    $texts = json_decode($text, true);

                    // The texts are translated: {"en": "", "fr": ""} is empty too
                    $seo[$key] = $text === '' || (is_array($texts) && ! array_filter($texts, filled(...))) ? null : $text;
                }

                // Only kept when it is asked for
                if (filter_var($value['noindex'] ?? false, FILTER_VALIDATE_BOOL)) {
                    $seo['noindex'] = true;
                }

                return ['seo' => array_filter($seo) ? json_encode($seo) : null];
            },
        );
    }

    /**
     * Whether the search engines are asked to leave this page out.
     */
    public function isHiddenFromSearch(): bool
    {
        return $this->seo['noindex'] ?? false;
    }

    /**
     * The title or the description for the search engines, in the current
     * language. Empty when it is not set.
     */
    public function seoText(string $key): string
    {
        $value = $this->seo[$key] ?? '';

        return Str::squish(is_array(json_decode($value, true)) ? Functions::trans($value) : $value);
    }

    /**
     * The full address of the image to share. Empty when it is not set.
     */
    public function seoImageUrl(): string
    {
        $image = $this->seo['image'] ?? '';

        if ($image === '') {
            return '';
        }

        // The social networks only read a full address
        return Functions::replaceEmptySpaces(Str::isUrl($image, ['http', 'https']) ? $image : url(Storage::disk('public')->url($image)));
    }

    /**
     * Get the options for generating the slug.
     */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug');
    }

    public function getRouteKeyName()
    {
        return 'slug'; // Use 'slug' attribute for route binding
    }
}
