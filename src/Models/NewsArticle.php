<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Helpers\SearchText;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Feed\Feedable;
use Spatie\Feed\FeedItem;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class NewsArticle extends Model implements Feedable
{
    use HasFactory, HasSlug, SoftDeletes;

    protected $guarded = [];

    protected $with = ['author', 'publisher'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_headline' => 'boolean',
        'allow_comments' => 'boolean',
    ];

    /**
     * Limit the query to the articles the public can read.
     *
     * @param  Builder<NewsArticle>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', NewsArticleStatus::PUBLISHED->value)
            ->where(function ($q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', Carbon::now());
            });
    }

    /**
     * Limit the query to the articles the given user can read. News and
     * content editors read them all: the menu and section editors let them
     * pick an article. Anyone else reads the published ones and their own.
     *
     * @param  Builder<NewsArticle>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): void
    {
        if ($user instanceof Authorizable) {
            foreach ([
                PermissionList::MANAGE_NEWS,
                PermissionList::CREATE_ARTICLE,
                PermissionList::EDIT_ARTICLE,
                PermissionList::DELETE_ARTICLE,
                PermissionList::MANAGE_CONTENT,
            ] as $permission) {
                if ($user->can($permission->value)) {
                    return;
                }
            }
        }

        $query->where(function ($q) use ($user) {
            $q->where(fn ($published) => $published->published());

            if ($user) {
                $q->orWhere('author_id', $user->getAuthIdentifier());
            }
        });
    }

    /**
     * Limit the query to the articles whose texts hold all the words. The
     * columns hold one text per language, as JSON, and the content its layout:
     * the database only makes a first choice, as it reads those codes too.
     *
     * @param  Builder<NewsArticle>  $query
     * @param  list<string>  $columns
     */
    public function scopeSearch(Builder $query, string $search, array $columns = ['title', 'summary', 'content']): void
    {
        if (SearchText::words($search) === []) {
            return;
        }

        $rows = SearchText::whereContains(self::query(), $columns, $search)->select(['id', ...$columns])->toBase();
        $ids = [];

        foreach ($rows->lazyById(200) as $row) {
            $texts = array_merge(...array_map(fn (string $column) => SearchText::languages($row->{$column}), $columns));

            if (SearchText::matches(array_map(fn (string $text) => html_entity_decode(strip_tags($text)), $texts), $search)) {
                $ids[] = $row->id;
            }
        }

        $query->whereKey($ids);
    }

    public function isVisibleTo(?Authenticatable $user): bool
    {
        return self::visibleTo($user)->whereKey($this->getKey())->exists();
    }

    /**
     * @return BelongsToMany<NewsCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(NewsCategory::class);
    }

    /**
     * @return BelongsToMany<NewsTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(NewsTag::class);
    }

    /**
     * @return HasMany<NewsComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(NewsComment::class, 'article_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function getAuthorNameAttribute()
    {
        return $this->author ? $this->author->name : null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publisher_id');
    }

    public function getPublisherNameAttribute()
    {
        return $this->publisher ? $this->publisher->name : null;
    }

    /**
     * Get featured image url from article featured image path.
     */
    public function getFeaturedImageUrlAttribute()
    {
        /* if (env('APP_ENV') == 'local' || env('APP_ENV') == 'development') {
            if ($this->foreign_featured_image) return $this->foreign_featured_image;
        } */

        if ($this->featured_image) {
            return Str::isUrl($this->featured_image, ['http', 'https']) ? $this->featured_image : Storage::disk('public')->url($this->featured_image);
        }

        return null;
    }

    /**
     * Get the options for generating the slug.
     */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function ($model) {
                return Functions::trans($model->title);
            })
            ->saveSlugsTo('slug');
    }

    /**
     * Address of the article on the site, or null when no permalink leads to
     * the articles.
     */
    public function publicUrl(): ?string
    {
        return Permalink::forArticles()?->urlOf($this);
    }

    /**
     * Create a new feed item for the current article.
     */
    public function toFeedItem(): FeedItem
    {
        return FeedItem::create([
            'id' => $this->id,
            'title' => Functions::trans($this->title),
            'summary' => Functions::trans($this->summary),
            'content' => Functions::trans($this->content),
            'updated' => Carbon::parse($this->published_at ?? $this->updated_at),
            'link' => $this->publicUrl() ?? url('article', $this->slug),
            // The account of the author may have been deleted
            'authorName' => trim((string) $this->author?->fullname) ?: (string) config('app.name'),
            'categories' => $this->categories->pluck('name')->map(function ($name) {
                return Functions::trans($name);
            })->all(),
            'tags' => $this->tags->pluck('name')->map(function ($name) {
                return Functions::trans($name);
            }),
        ]);
    }
}
