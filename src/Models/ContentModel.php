<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Casts\Json;
use Creopse\Creopse\Enums\ContentModel\AccessScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class ContentModel extends Model
{
    use HasFactory, HasSlug;

    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'data_structure' => Json::class,
        'has_permalink' => 'boolean',
    ];

    /**
     * Whether the visitors of the site can send items, with a form.
     */
    public function isUserEditable(): bool
    {
        return $this->access_scope === AccessScope::USER_EDITABLE->value;
    }

    /**
     * @return HasMany<ContentModelItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ContentModelItem::class, 'content_model_id');
    }

    /**
     * Get image url from category image path.
     */
    public function getImageUrlAttribute()
    {
        if ($this->image) {
            return Str::isUrl($this->image, ['http', 'https']) ? $this->image : Storage::disk('public')->url($this->image);
        }

        return null;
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
}
