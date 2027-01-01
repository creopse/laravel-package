<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

class Permalink extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        Relation::morphMap([
            PermalinkContentType::NEWS_ARTICLE->value => NewsArticle::class,
            PermalinkContentType::NEWS_CATEGORY->value => NewsCategory::class,
            PermalinkContentType::NEWS_TAG->value => NewsTag::class,
            PermalinkContentType::CONTENT_MODEL->value => ContentModel::class,
        ]);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function content(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }

    /**
     * Address of a content under this permalink, or null when the content has
     * no value for the parameter of the address.
     */
    public function urlOf(Model $content): ?string
    {
        $param = (string) $this->content_param;

        $value = $content instanceof ContentModelItem && $param !== 'id'
            ? data_get($content->content_model_data, ['index', $param])
            : $content->getAttribute($param);

        return is_scalar($value) && (string) $value !== ''
            ? app(SiteLanguages::class)->localize(url(rtrim((string) $this->path_prefix, '/').'/'.rawurlencode((string) $value)))
            : null;
    }

    /**
     * The permalink of the articles, looked up once per request.
     */
    public static function forArticles(): ?self
    {
        return once(fn () => self::query()
            ->where('content_type', PermalinkContentType::NEWS_ARTICLE->value)
            ->whereNotNull('page_id')
            ->orderBy('id')
            ->first());
    }
}
