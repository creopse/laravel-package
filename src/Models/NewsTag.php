<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Helpers\SearchText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class NewsTag extends Model
{
    use HasFactory, HasSlug, SoftDeletes;

    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @return BelongsToMany<NewsArticle, $this>
     */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(NewsArticle::class);
    }

    /**
     * Get the options for generating the slug.
     */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function ($model) {
                return Functions::trans($model->name);
            })
            ->saveSlugsTo('slug');
    }

    /**
     * The tags to give to an article: those already known come as their id, and
     * the new ones as the text that was typed.
     *
     * @param  array<int, mixed>  $tags
     * @return list<int>
     */
    public static function idsOf(array $tags): array
    {
        $ids = [];

        foreach ($tags as $tag) {
            if (is_int($tag) || (is_numeric($tag) && self::whereKey($tag)->exists())) {
                $ids[] = (int) $tag;

                continue;
            }

            $name = trim((string) $tag);

            if ($name === '') {
                continue;
            }

            $known = self::query()->toBase()->get(['id', 'name'])
                ->first(fn (object $row) => in_array($name, SearchText::languages($row->name), true));

            $ids[] = (int) ($known->id ?? self::create([
                'name' => json_encode(['en' => $name, 'fr' => $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ])->id);
        }

        return array_values(array_unique($ids));
    }
}
