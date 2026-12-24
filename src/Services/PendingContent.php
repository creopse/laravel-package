<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\Page;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Str;

/**
 * What waits for someone who manages the site: the articles to review, the
 * changes that are not published and the last comments.
 *
 * Each part is null for a user who does not manage that content.
 */
class PendingContent
{
    public function __construct(private readonly ImageVariants $images)
    {
        //
    }

    // How many of each are listed. The totals count them all
    private const LIMIT = 5;

    private const COMMENT_DAYS = 7;

    /**
     * @return array{articles: ?array<string, mixed>, drafts: ?array<string, mixed>, comments: ?array<string, mixed>}
     */
    public function for(Authorizable $user): array
    {
        $news = $user->can(PermissionList::MANAGE_NEWS->value);
        $content = $user->can(PermissionList::MANAGE_CONTENT->value);

        return [
            'articles' => $news ? $this->articles() : null,
            'drafts' => $news || $content ? $this->drafts($news, $content) : null,
            'comments' => $news ? $this->comments() : null,
        ];
    }

    /**
     * The first to wait comes first.
     *
     * @return array<string, mixed>
     */
    private function articles(): array
    {
        $articles = NewsArticle::where('status', NewsArticleStatus::PENDING->value);

        return [
            'total' => $articles->count(),
            'items' => $articles->with('author')->oldest('updated_at')->oldest('id')->limit(self::LIMIT)
                ->get(['id', 'title', 'featured_image', 'author_id', 'updated_at'])
                ->map(fn (NewsArticle $article) => [
                    'id' => $article->id,
                    'title' => $article->title,
                    'image' => $this->imageOf($article),
                    'user' => $article->author?->fullname,
                    'date' => $article->updated_at,
                ])->values(),
        ];
    }

    /**
     * The drafts of a page and of its sections count as one: they are published
     * together.
     *
     * @return array<string, mixed>
     */
    private function drafts(bool $news, bool $content): array
    {
        $drafts = ContentDraft::with('user')
            ->select(['id', 'type', 'key', 'user_id', 'updated_at'])
            ->whereIn('type', [
                ...($news ? [ContentHistory::ARTICLE] : []),
                ...($content ? [ContentHistory::ITEM, ContentHistory::PAGE, ContentHistory::SECTION] : []),
            ])
            ->latest('updated_at')
            ->get()
            ->map(fn (ContentDraft $draft) => [
                'type' => $draft->type === ContentHistory::SECTION ? ContentHistory::PAGE : $draft->type,
                'id' => (int) Str::before($draft->key, ':'),
                'user' => $draft->user?->fullname,
                'avatar' => $draft->user?->avatar_url,
                'date' => $draft->updated_at,
            ])
            ->unique(fn (array $draft) => "{$draft['type']}:{$draft['id']}");

        $ids = fn (string $type) => $drafts->where('type', $type)->pluck('id');

        // Without those whose content no longer exists
        $existing = [
            ContentHistory::ARTICLE => NewsArticle::whereKey($ids(ContentHistory::ARTICLE))->pluck('title', 'id'),
            ContentHistory::ITEM => ContentModelItem::whereKey($ids(ContentHistory::ITEM))->pluck('title', 'id'),
            ContentHistory::PAGE => Page::whereKey($ids(ContentHistory::PAGE))->pluck('title', 'id'),
        ];
        $drafts = $drafts->filter(fn (array $draft) => $existing[$draft['type']]->has($draft['id']));
        $listed = $drafts->take(self::LIMIT);

        $items = ContentModelItem::with('contentModel')->whereKey($listed->where('type', ContentHistory::ITEM)->pluck('id'))->get()->keyBy('id');
        $slugs = Page::whereKey($listed->where('type', ContentHistory::PAGE)->pluck('id'))->pluck('slug', 'id');

        return [
            'total' => $drafts->count(),
            'items' => $listed->map(fn (array $draft) => [
                ...$draft,
                'title' => $existing[$draft['type']][$draft['id']],
                ...match ($draft['type']) {
                    // The title of an item can be one of its fields
                    ContentHistory::ITEM => [
                        'contentModelData' => $items[$draft['id']]->content_model_data,
                        'contentModel' => [
                            'id' => $items[$draft['id']]->contentModel?->id,
                            'title' => $items[$draft['id']]->contentModel?->title,
                            'titleFieldName' => $items[$draft['id']]->contentModel?->title_field_name,
                        ],
                    ],
                    ContentHistory::PAGE => ['slug' => $slugs[$draft['id']]],
                    default => [],
                },
            ])->values(),
        ];
    }

    /**
     * Those to approve, the first to wait first. On a site that shows them as
     * soon as they are sent, the last ones: they are only to read.
     *
     * @return array<string, mixed>
     */
    private function comments(): array
    {
        $toApprove = AppSetting::isOn(AppSetting::APPROVE_COMMENTS, true) || NewsComment::awaitingApproval()->exists();

        $comments = $toApprove
            ? NewsComment::awaitingApproval()->oldest()->oldest('id')
            : NewsComment::where('is_active', true)->where('created_at', '>=', now()->subDays(self::COMMENT_DAYS))->latest();

        return [
            'total' => $comments->count(),
            'to_approve' => $toApprove,
            'days' => self::COMMENT_DAYS,
            'items' => $comments->with('article:id,title')->limit(self::LIMIT)->get()
                ->map(fn (NewsComment $comment) => [
                    'id' => $comment->id,
                    'content' => Str::limit((string) $comment->content, 150),
                    'user' => $comment->name ?: $comment->author?->fullname,
                    'avatar' => $comment->author?->avatar_url,
                    'article' => $comment->article?->title,
                    'date' => $comment->created_at,
                ])->values(),
        ];
    }

    /**
     * A light copy when there is one.
     */
    private function imageOf(NewsArticle $article): ?string
    {
        $path = (string) $article->featured_image;

        return $path !== '' && ! Str::isUrl($path) ? $this->images->preview($path) ?? $article->featured_image_url : $article->featured_image_url;
    }
}
