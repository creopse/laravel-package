<?php

namespace Creopse\Creopse\Services;

use Closure;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\ContentVersion;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the last versions of the contents, to see who changed what and to put
 * one back.
 *
 * A version holds the content only. Whether it is published, its address and
 * its author stay as they are when a version is put back.
 */
class ContentHistory
{
    public const ARTICLE = 'article';

    public const ITEM = 'item';

    // The content of a section on a page. Its key is made by sectionKey()
    public const SECTION = 'section';

    // Which sections a page holds, in which order, and which are hidden
    public const PAGE = 'page';

    public const TYPES = [self::ARTICLE, self::ITEM, self::SECTION, self::PAGE];

    private const ATTRIBUTES = [
        self::ARTICLE => ['title', 'summary', 'content', 'featured_image', 'legend', 'allow_comments', 'is_headline'],
        self::ITEM => ['title', 'content_model_data'],
        self::SECTION => ['data', 'settings'],
        self::PAGE => ['title', 'content', 'seo', 'sections_order', 'sections_disabled'],
    ];

    public static function sectionKey(int|string|null $pageId, int|string $sectionId, ?string $linkId): string
    {
        return "{$pageId}:{$sectionId}:{$linkId}";
    }

    /**
     * Run a change, and keep the content as it was before and after it.
     *
     * The content before is only added when the history does not have it yet:
     * the first time, or after a change made by a command or by a plugin.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function track(string $type, int|string $key, Closure $change, ?ContentVersion $restored = null): mixed
    {
        if ($this->limit() < 1) {
            // All at once here too: what follows the contents is told once it is over
            return DB::transaction(fn () => $change());
        }

        return DB::transaction(function () use ($type, $key, $change, $restored) {
            $sections = $type === self::PAGE ? $this->sectionsOf($key) : null;
            $before = $this->find($type, $key);

            if ($before) {
                $this->keepIfUnknown($type, $key, $before);
            }

            // A section taken out of the page loses its content: without a last
            // version, it could not come back with the page
            $sections?->each(fn (PageSection $section) => $this->keepIfUnknown(self::SECTION, $this->keyOf($section), $section));

            $previous = $before ? $this->state($type, $before) : null;
            $result = $change();
            $after = $this->find($type, $key);

            if ($after && ! $this->same($previous, $state = $this->state($type, $after))) {
                $this->add($type, $key, $state, [
                    'user_id' => Auth::guard('sanctum')->id() ?? Auth::id(),
                    'restored_from' => $restored?->created_at,
                ]);
            }

            return $result;
        });
    }

    /**
     * Keep the first version of a content that has just been created.
     *
     * @template T of Model
     *
     * @param  T  $subject
     * @return T
     */
    public function start(string $type, Model $subject): Model
    {
        if ($this->limit() > 0) {
            $this->add($type, $subject->getKey(), $this->state($type, $subject->fresh() ?? $subject), [
                'user_id' => Auth::guard('sanctum')->id() ?? Auth::id(),
            ]);
        }

        return $subject;
    }

    /**
     * Put a version back. It becomes a new version, so this can be undone too.
     */
    public function restore(ContentVersion $version): bool
    {
        $subject = $this->find($version->type, $version->key);

        if (! $subject) {
            return false;
        }

        $this->track($version->type, $version->key, function () use ($version, $subject) {
            $slug = $subject->getAttribute('slug');

            $subject->fill(array_intersect_key($version->state, array_flip(self::ATTRIBUTES[$version->type])));
            $subject->save();

            // The slug follows the title. The address must not change here
            if ($slug !== null && $subject->getAttribute('slug') !== $slug) {
                $subject->setAttribute('slug', $slug);
                $subject->saveQuietly();
            }

            if ($subject instanceof NewsArticle) {
                // Some may have been deleted since
                $subject->tags()->sync(NewsTag::whereKey($version->state['tags'] ?? [])->pluck('id'));
                $subject->categories()->sync(NewsCategory::whereKey($version->state['categories'] ?? [])->pluck('id'));
            } elseif ($subject instanceof ContentModelItem) {
                $subject->relatedItems()->sync(ContentModelItem::whereKey($version->state['related_items'] ?? [])->pluck('id'));
            } elseif ($subject instanceof Page) {
                $this->bringBackSections($subject, $version->state['sections'] ?? []);
            }
        }, $version);

        return true;
    }

    /**
     * Forget a deleted content, along with its draft.
     */
    public function forget(string $type, int|string $key): void
    {
        ContentVersion::where('type', $type)->where('key', (string) $key)->delete();

        if ($type === self::PAGE) {
            ContentVersion::where('type', self::SECTION)->where('key', 'like', "{$key}:%")->delete();
        }

        app(ContentDrafts::class)->forget($type, $key);
    }

    /**
     * @return Collection<int, ContentVersion> the last one first
     */
    public function versions(string $type, int|string $key): Collection
    {
        return ContentVersion::with('user')->where('type', $type)->where('key', (string) $key)->latest('id')->get();
    }

    public function find(string $type, int|string $key): ?Model
    {
        if ($type === self::SECTION) {
            [$pageId, $sectionId, $linkId] = array_pad(explode(':', (string) $key, 3), 3, null);

            return PageSection::where('page_id', $pageId)->where('section_id', $sectionId)->where('link_id', $linkId)->first();
        }

        return match ($type) {
            self::ARTICLE => NewsArticle::withTrashed()->with(['tags', 'categories'])->find($key),
            self::ITEM => ContentModelItem::find($key),
            self::PAGE => Page::find($key),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function state(string $type, Model $subject): array
    {
        $state = $subject->only(self::ATTRIBUTES[$type]);

        if ($subject instanceof NewsArticle) {
            $state['tags'] = $subject->tags->modelKeys();
            $state['categories'] = $subject->categories->modelKeys();
        } elseif ($subject instanceof ContentModelItem) {
            $state['related_items'] = $subject->relatedItems->modelKeys();
        } elseif ($subject instanceof Page) {
            $state['sections'] = $this->sectionsOf($subject->id)
                ->map(fn (PageSection $section) => $section->only([
                    'section_id', 'link_id', 'link_title', 'data_source_page_id', 'data_source_link_id',
                ]))
                ->all();
        }

        return $state;
    }

    /**
     * MySQL does not keep the order of the keys in its JSON columns.
     */
    public function same(mixed $one, mixed $other): bool
    {
        $sort = function (mixed $value) use (&$sort) {
            if (! is_array($value)) {
                return $value;
            }

            ksort($value);

            return array_map($sort, $value);
        };

        return json_encode($sort($one)) === json_encode($sort($other));
    }

    /**
     * Whether a version is the content as it is now. One kept before an
     * attribute existed says nothing about it: it had no value then.
     *
     * @param  array<string, mixed>  $state
     */
    public function holds(ContentVersion $version, array $state): bool
    {
        return $this->same($version->state + array_fill_keys(self::ATTRIBUTES[$version->type], null), $state);
    }

    private function limit(): int
    {
        return (int) config('creopse.content_versions', 30);
    }

    private function keepIfUnknown(string $type, int|string $key, Model $subject): void
    {
        $state = $this->state($type, $subject);
        $last = ContentVersion::where('type', $type)->where('key', (string) $key)->latest('id')->first();

        if (! $last || ! $this->holds($last, $state)) {
            $this->add($type, $key, $state, ['created_at' => $subject->getAttribute('updated_at') ?? now()]);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $details
     */
    private function add(string $type, int|string $key, array $state, array $details): void
    {
        ContentVersion::create(['type' => $type, 'key' => (string) $key, 'state' => $state, ...$details]);

        $oldest = ContentVersion::where('type', $type)->where('key', (string) $key)
            ->latest('id')->skip($this->limit() - 1)->value('id');

        if ($oldest) {
            ContentVersion::where('type', $type)->where('key', (string) $key)->where('id', '<', $oldest)->delete();
        }
    }

    /**
     * @return Collection<int, PageSection>
     */
    private function sectionsOf(int|string $pageId): Collection
    {
        return PageSection::where('page_id', $pageId)->orderBy('section_id')->orderBy('link_id')->get();
    }

    private function keyOf(PageSection $section): string
    {
        return self::sectionKey($section->getAttribute('page_id'), $section->getAttribute('section_id'), $section->getAttribute('link_id'));
    }

    /**
     * Those added since the version stay on the page.
     *
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function bringBackSections(Page $page, array $sections): void
    {
        $existing = $this->sectionsOf($page->id)->map(fn (PageSection $section) => $this->keyOf($section));

        foreach ($sections as $section) {
            $key = self::sectionKey($page->id, $section['section_id'], $section['link_id']);

            if ($existing->contains($key) || ! DB::table('sections')->where('id', $section['section_id'])->exists()) {
                continue;
            }

            $content = ContentVersion::where('type', self::SECTION)->where('key', $key)->latest('id')->first();

            PageSection::create([
                ...$section,
                'page_id' => $page->id,
                'data' => $content->state['data'] ?? null,
                'settings' => $content->state['settings'] ?? null,
            ]);
        }

        $page->unsetRelation('sections');
    }
}
