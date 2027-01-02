<?php

namespace Creopse\Creopse\Listeners;

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Events\Auth\UserRegisteredEvent;
use Creopse\Creopse\Events\Content\ContentCreatedEvent;
use Creopse\Creopse\Events\Content\ContentDeletedEvent;
use Creopse\Creopse\Events\Content\ContentEvent;
use Creopse\Creopse\Events\Content\ContentPublishedEvent;
use Creopse\Creopse\Events\Content\ContentRestoredEvent;
use Creopse\Creopse\Events\Content\ContentUnpublishedEvent;
use Creopse\Creopse\Events\Content\ContentUpdatedEvent;
use Creopse\Creopse\Events\Content\FormMessageEvent;
use Creopse\Creopse\Events\News\CommentCreatedEvent;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\FormMessage;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Webhooks\Webhooks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the webhooks say of each event.
 */
class WebhookSubscriber
{
    private const CONTENT_EVENTS = [
        ContentCreatedEvent::class => 'created',
        ContentUpdatedEvent::class => 'updated',
        // Out of the trash: the other tool gets the content again
        ContentRestoredEvent::class => 'updated',
        ContentPublishedEvent::class => 'published',
        ContentUnpublishedEvent::class => 'unpublished',
        ContentDeletedEvent::class => 'deleted',
    ];

    public function __construct(private readonly Webhooks $webhooks) {}

    /**
     * @return array<class-string, string>
     */
    public function subscribe(): array
    {
        return [
            ...array_fill_keys(array_keys(self::CONTENT_EVENTS), 'onContent'),
            FormMessageEvent::class => 'onFormMessage',
            CommentCreatedEvent::class => 'onComment',
            UserRegisteredEvent::class => 'onUser',
        ];
    }

    public function onContent(ContentEvent $event): void
    {
        $name = $event->type.'.'.self::CONTENT_EVENTS[$event::class];

        $this->webhooks->tell($name, fn () => $event instanceof ContentDeletedEvent
            ? [
                'id' => $event->id,
                'title' => self::text($event->attributes['title'] ?? null),
                'permanently' => $event->permanently,
            ]
            : $this->describe($event->content()), $event instanceof ContentDeletedEvent ? null : $event->content());
    }

    public function onFormMessage(FormMessageEvent $event): void
    {
        $about = (new FormMessage)->forceFill(['id' => $event->messageId]);

        $this->webhooks->tell('form.message', function () use ($event) {
            $message = FormMessage::with('form')->find($event->messageId);

            return $message ? [
                'id' => $message->id,
                'form' => ['name' => $message->form->name, 'title' => self::text($message->form->title)],
                'fields' => collect($message->data)->mapWithKeys(fn (array $entry) => [$entry['key'] => self::valueOf($entry)])->all(),
                'email' => $message->email(),
                'language' => $message->locale,
                'page' => $message->page,
                'sent_at' => self::date($message->created_at),
            ] : null;
        }, $about);
    }

    public function onComment(CommentCreatedEvent $event): void
    {
        $this->webhooks->tell('comment.created', function () use ($event) {
            $comment = NewsComment::with('article')->find($event->commentId);

            return $comment ? [
                'id' => $comment->getKey(),
                'article' => $comment->article ? ['id' => $comment->article->getKey(), 'title' => self::text($comment->article->getAttribute('title'))] : null,
                'name' => $comment->getAttribute('name') ?: ($comment->author ? trim($comment->author->firstname.' '.$comment->author->lastname) : null),
                'content' => $comment->getAttribute('content'),
                'is_visible' => (bool) $comment->getAttribute('is_active'),
                'created_at' => self::date($comment->getAttribute('created_at')),
            ] : null;
        }, (new NewsComment)->forceFill(['id' => $event->commentId]));
    }

    public function onUser(UserRegisteredEvent $event): void
    {
        $this->webhooks->tell('user.registered', function () use ($event) {
            $user = User::find($event->userId);

            return $user ? [
                'id' => $user->getKey(),
                'firstname' => $user->getAttribute('firstname'),
                'lastname' => $user->getAttribute('lastname'),
                'email' => $user->getAttribute('email'),
                'created_at' => self::date($user->getAttribute('created_at')),
            ] : null;
        }, (new User)->forceFill(['id' => $event->userId]));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function describe(?Model $content): ?array
    {
        if (! $content) {
            return null;
        }

        $common = [
            'id' => $content->getKey(),
            'title' => self::text($content->getAttribute('title')),
            'updated_at' => self::date($content->getAttribute('updated_at')),
        ];

        return match (true) {
            $content instanceof NewsArticle => [
                ...$common,
                'slug' => $content->getAttribute('slug'),
                'summary' => self::text($content->getAttribute('summary')),
                'is_published' => (int) $content->getRawOriginal('status') === NewsArticleStatus::PUBLISHED->value,
                'published_at' => self::date($content->getAttribute('published_at')),
                'url' => Permalink::forArticles()?->urlOf($content),
            ],
            $content instanceof ContentModelItem => [
                ...$common,
                'model' => ContentModel::find($content->getAttribute('content_model_id'))?->getAttribute('name'),
                'is_active' => (bool) $content->getAttribute('is_active'),
                'content' => $content->getAttribute('content_model_data'),
                'url' => $this->permalinkOf($content)?->urlOf($content),
            ],
            default => $common,
        };
    }

    private function permalinkOf(ContentModelItem $item): ?Permalink
    {
        return Permalink::where('content_type', PermalinkContentType::CONTENT_MODEL->value)
            ->where('content_id', $item->getAttribute('content_model_id'))
            ->whereNotNull('page_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array{key: string, label: string, type: string, value: mixed}  $entry
     */
    private static function valueOf(array $entry): mixed
    {
        return match (true) {
            $entry['value'] === null, $entry['type'] === 'consent' => $entry['value'],
            // The file stays on the site: it is read in the panel
            $entry['type'] === 'file' => ['name' => $entry['value']['name'] ?? null, 'size' => $entry['value']['size'] ?? null],
            $entry['type'] === 'checkboxes' => array_map(self::text(...), array_values((array) $entry['value'])),
            default => in_array($entry['type'], ['select', 'radio'], true) ? self::text($entry['value']) : $entry['value'],
        };
    }

    /**
     * A text by language when it has several, or the text itself.
     */
    private static function text(mixed $text): mixed
    {
        $languages = is_string($text) ? json_decode($text, true) : null;

        return is_array($languages) ? $languages : $text;
    }

    private static function date(mixed $date): ?string
    {
        return $date ? Carbon::parse($date)->toIso8601ZuluString() : null;
    }
}
