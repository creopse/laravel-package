<?php

namespace Creopse\Creopse\Observers;

use Closure;
use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Events\Content\ContentCreatedEvent;
use Creopse\Creopse\Events\Content\ContentDeletedEvent;
use Creopse\Creopse\Events\Content\ContentEvent;
use Creopse\Creopse\Events\Content\ContentPublishedEvent;
use Creopse\Creopse\Events\Content\ContentRestoredEvent;
use Creopse\Creopse\Events\Content\ContentUnpublishedEvent;
use Creopse\Creopse\Events\Content\ContentUpdatedEvent;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\PageSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use WeakMap;

/**
 * Tells the plugins and the site what happens to the contents.
 */
class ContentObserver
{
    private const LAST_LOOK = 'creopse.published-articles.last-look';

    /** @var WeakMap<Model, true> between `created` and `saved`, which follows it */
    private WeakMap $new;

    /** @var array<string, true> what the transaction being committed already told */
    private array $told = [];

    public function __construct()
    {
        $this->new = new WeakMap;
    }

    public function watch(): void
    {
        foreach (ContentEvent::TYPES as $type => $model) {
            $model::created(fn (Model $content) => $this->created($type, $content));
            $model::saved(fn (Model $content) => $this->saved($type, $content));
            $model::deleted(fn (Model $content) => $this->deleted($type, $content));

            if (method_exists($model, 'restored')) {
                $model::restored(fn (Model $content) => $this->tell(ContentRestoredEvent::class, $type, $content->getKey()));
            }
        }

        // What a page shows is in its sections
        foreach (['saved', 'deleted'] as $change) {
            PageSection::$change(fn (PageSection $section) => $this->tell(
                ContentUpdatedEvent::class,
                ContentEvent::PAGE,
                $section->getAttribute('page_id'),
            ));
        }
    }

    /**
     * The articles whose time came since the last look. Nothing is saved then: only
     * the clock publishes them.
     */
    public function tellScheduled(): void
    {
        $now = Carbon::now();
        $last = Cache::get(self::LAST_LOOK, fn () => $now->copy()->subMinutes(2));
        Cache::forever(self::LAST_LOOK, $now);

        NewsArticle::query()->withoutEagerLoads()
            ->where('status', NewsArticleStatus::PUBLISHED->value)
            ->where('published_at', '>', $last)
            ->where('published_at', '<=', $now)
            // The others were told when they were saved
            ->whereColumn('updated_at', '<', 'published_at')
            ->eachById(fn (NewsArticle $article) => $this->tell(ContentPublishedEvent::class, ContentEvent::ARTICLE, $article->getKey()));
    }

    private function created(string $type, Model $content): void
    {
        $this->new[$content] = true;
        $this->tell(ContentCreatedEvent::class, $type, $content->getKey());

        if ($this->isPublic($content, $content->getAttributes())) {
            $this->tell(ContentPublishedEvent::class, $type, $content->getKey());
        }
    }

    private function saved(string $type, Model $content): void
    {
        if (isset($this->new[$content])) {
            unset($this->new[$content]);

            return;
        }

        // Coming back from the trash has an event of its own
        if ($content->getRawOriginal('deleted_at') === null) {
            $this->tell(ContentUpdatedEvent::class, $type, $content->getKey());
        }

        $was = $this->isPublic($content, $content->getRawOriginal());
        $is = $this->isPublic($content, $content->getAttributes());

        if ($was !== $is) {
            $this->tell($is ? ContentPublishedEvent::class : ContentUnpublishedEvent::class, $type, $content->getKey());
        }
    }

    private function deleted(string $type, Model $content): void
    {
        $permanently = ! $content->exists;
        $attributes = $content->getAttributes();

        $this->tell(ContentDeletedEvent::class, $type, $content->getKey(), fn (int $id) => new ContentDeletedEvent($type, $id, $permanently, $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function isPublic(Model $content, array $attributes): bool
    {
        return match (true) {
            ($attributes['deleted_at'] ?? null) !== null => false,
            // Active unless told otherwise, as in the database
            $content instanceof ContentModelItem => (bool) ($attributes['is_active'] ?? true),
            $content instanceof NewsArticle => $this->isPublished($attributes['status'] ?? null)
                && (empty($attributes['published_at']) || Carbon::parse($attributes['published_at'])->lte(Carbon::now())),
            default => false,
        };
    }

    private function isPublished(mixed $status): bool
    {
        return ($status instanceof NewsArticleStatus ? $status->value : (int) $status) === NewsArticleStatus::PUBLISHED->value;
    }

    /**
     * Once everything is saved, and once for all that a transaction changed.
     *
     * @param  class-string<ContentEvent>  $event
     * @param  (Closure(int): ContentEvent)|null  $make
     */
    private function tell(string $event, string $type, mixed $id, ?Closure $make = null): void
    {
        $id = (int) $id;
        $this->told = [];

        DB::afterCommit(function () use ($event, $type, $id, $make) {
            $key = "{$type}:{$id}:";
            $isNew = $event === ContentUpdatedEvent::class && isset($this->told[$key.ContentCreatedEvent::class]);

            if ($isNew || isset($this->told[$key.$event])) {
                return;
            }

            $this->told[$key.$event] = true;
            Event::dispatch($make ? $make($id) : new $event($type, $id));
        });
    }
}
