<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\ContentType;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MenuItem extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $with = ['group', 'type'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
        'is_visible' => 'boolean',
    ];

    /**
     * Get image url from menu item image path.
     */
    public function getImageUrlAttribute()
    {
        if ($this->image) {
            return Str::isUrl($this->image, ['http', 'https']) ? $this->image : Storage::disk('public')->url($this->image);
        }

        return null;
    }

    /**
     * Set the `content` attribute to the article, category, tag or content
     * item the menu item leads to. Menus are sent with every page of the
     * site: neither an unpublished content nor the contact details of an
     * author may go through here.
     */
    public function loadContentFor(?Authenticatable $user): static
    {
        static::loadContentsFor(collect([$this]), $user);

        return $this;
    }

    /**
     * Same as loadContentFor(), with one query for each type of content.
     *
     * @param  Collection<int, covariant self>  $items
     */
    public static function loadContentsFor(Collection $items, ?Authenticatable $user): void
    {
        $items
            ->filter(fn (self $item) => $item->content_type && $item->content_id)
            ->groupBy('content_type')
            ->each(function (Collection $items, string $type) use ($user) {
                $ids = $items->pluck('content_id')->unique();

                $contents = match (ContentType::tryFrom($type)) {
                    ContentType::NEWS_ARTICLE => NewsArticle::findMany($ids),
                    ContentType::CONTENT_MODEL => ContentModelItem::findMany($ids),
                    ContentType::NEWS_CATEGORY => NewsCategory::findMany($ids),
                    ContentType::NEWS_TAG => NewsTag::findMany($ids),
                    null => collect(),
                };

                $items->each(fn (self $item) => $item->setContentFor($user, $contents->firstWhere('id', $item->content_id)));
            });
    }

    private function setContentFor(?Authenticatable $user, NewsArticle|ContentModelItem|NewsCategory|NewsTag|null $content): void
    {
        if ($content instanceof NewsArticle) {
            $content->author?->setVisible(User::PUBLIC_ATTRIBUTES);
            $content->publisher?->setVisible(User::PUBLIC_ATTRIBUTES);
        } elseif ($content instanceof ContentModelItem) {
            $content->hidePrivateDataFrom($user);
        }

        $isHidden = ($content instanceof NewsArticle || $content instanceof ContentModelItem)
            && ! $content->isVisibleTo($user);

        // Only the ids are left, rather than null: the sites build the link
        // from this content and fail to render without it.
        $this->setAttribute('content', $isHidden
            ? $content->only($content instanceof ContentModelItem ? ['id', 'content_model_id'] : ['id'])
            : $content?->toArray());
    }

    /**
     * @return BelongsTo<Menu, $this>
     */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'menu_id');
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }

    /**
     * @return BelongsTo<MenuItemType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MenuItemType::class, 'menu_item_type_id');
    }

    /**
     * @return BelongsTo<MenuItemGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MenuItemGroup::class, 'menu_item_group_id');
    }

    /**
     * @return BelongsTo<static, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    /**
     * @return HasMany<static, $this>
     */
    public function subMenuItems(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }
}
