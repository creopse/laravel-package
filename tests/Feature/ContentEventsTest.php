<?php

// The plugins follow what happens to the contents, whoever changes them.

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Events\Content\ContentCreatedEvent;
use Creopse\Creopse\Events\Content\ContentDeletedEvent;
use Creopse\Creopse\Events\Content\ContentPublishedEvent;
use Creopse\Creopse\Events\Content\ContentRestoredEvent;
use Creopse\Creopse\Events\Content\ContentUnpublishedEvent;
use Creopse\Creopse\Events\Content\ContentUpdatedEvent;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Observers\ContentObserver;
use Creopse\Creopse\PluginManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->told = [];

    foreach ([ContentCreatedEvent::class, ContentUpdatedEvent::class, ContentPublishedEvent::class, ContentUnpublishedEvent::class, ContentDeletedEvent::class, ContentRestoredEvent::class] as $event) {
        Event::listen($event, function ($event) {
            $this->told[] = str_replace(['Content', 'Event'], '', class_basename($event)).' '.$event->type;
        });
    }

    $this->since = function (callable $change) {
        $this->told = [];
        $change();

        return $this->told;
    };
});

$article = fn (array $attributes = []) => NewsArticle::create($attributes + [
    'title' => '{"en": "News"}', 'content' => '{"en": "Text"}', 'status' => NewsArticleStatus::DRAFT->value,
]);

it('tells the life of an article', function () use ($article) {
    $news = null;

    expect(($this->since)(function () use (&$news, $article) {
        $news = $article();
    }))->toBe(['Created article'])
        ->and(($this->since)(fn () => $news->update(['status' => NewsArticleStatus::PUBLISHED->value])))->toBe(['Updated article', 'Published article'])
        ->and(($this->since)(fn () => $news->update(['title' => '{"en": "Other"}'])))->toBe(['Updated article'])
        ->and(($this->since)(fn () => $news->update(['status' => NewsArticleStatus::TRASH->value])))->toBe(['Updated article', 'Unpublished article'])
        ->and(($this->since)(fn () => $news->delete()))->toBe(['Deleted article'])
        ->and(($this->since)(fn () => $news->restore()))->toBe(['Restored article'])
        ->and(($this->since)(fn () => $article(['status' => NewsArticleStatus::PUBLISHED->value])))->toBe(['Created article', 'Published article']);
});

it('tells about an article once it has its categories', function () {
    $user = User::factory()->create();
    $user->givePermissionTo([PermissionList::MANAGE_NEWS->value, PermissionList::CREATE_ARTICLE->value, PermissionList::EDIT_ARTICLE->value]);
    Sanctum::actingAs($user, ['*']);
    $category = NewsCategory::create(['name' => '{"en": "Life"}']);
    $seen = [];
    $look = function ($event) use (&$seen) {
        $seen[] = [class_basename($event), $event->content()->categories()->count()];
    };
    Event::listen(ContentCreatedEvent::class, $look);
    Event::listen(ContentUpdatedEvent::class, $look);

    $id = $this->postJson('/api/news-articles', [
        'title' => '{"en": "News"}', 'content' => '{"en": "Text"}', 'summary' => '{"en": "Short"}', 'status' => NewsArticleStatus::DRAFT->value,
        'author_id' => $user->id, 'categories' => [$category->id], 'tags' => [], 'featured_image' => 'media/a.jpg', 'allow_comments' => true, 'is_headline' => false,
    ])->assertCreated()->json('data.id');
    // Nothing of the article itself changes
    $this->putJson("/api/news-articles/{$id}", ['categories' => []])->assertOk();

    expect($seen)->toBe([['ContentCreatedEvent', 1], ['ContentUpdatedEvent', 0]]);
});

it('tells about an article published for later when its time comes, once', function () use ($article) {
    $news = $article(['status' => NewsArticleStatus::PUBLISHED->value, 'published_at' => now()->addHour()]);
    $watch = app(ContentObserver::class);

    expect($this->told)->toBe(['Created article'])
        ->and(($this->since)(fn () => $watch->tellScheduled()))->toBe([]);

    $this->travel(61)->minutes();
    expect(($this->since)(fn () => $watch->tellScheduled()))->toBe(['Published article'])
        ->and(($this->since)(fn () => $watch->tellScheduled()))->toBe([])
        // Already public: saving it again publishes nothing
        ->and(($this->since)(fn () => $news->fresh()->update(['title' => '{"en": "Other"}'])))->toBe(['Updated article']);
});

it('tells about a page when the content of its sections changes, once for all', function () {
    $page = Page::create(['name' => 'home', 'title' => '{"en": "Home"}']);
    $sections = collect(['hero', 'footer'])->map(fn ($name) => Section::create(['name' => $name, 'title' => "{\"en\": \"$name\"}"]));

    expect(($this->since)(fn () => DB::transaction(fn () => $page->sections()->sync($sections->pluck('id')))))->toBe(['Updated page'])
        ->and(($this->since)(fn () => PageSection::where('page_id', $page->id)->first()->update(['data' => ['a' => 1]])))->toBe(['Updated page'])
        ->and(($this->since)(fn () => $page->delete()))->toBe(['Deleted page']);
});

it('tells about the items and the files, and what a deleted one held', function () {
    $model = ContentModel::create(['name' => 'team', 'title' => '{"en": "Team"}']);
    $item = ContentModelItem::create(['title' => '{"en": "Ada"}', 'content_model_id' => $model->id, 'content_model_data' => []]);
    $file = MediaFile::create(['name' => 'a.jpg', 'path' => 'media/a.jpg', 'type' => 1, 'size' => 1]);
    $held = [];
    Event::listen(ContentDeletedEvent::class, function ($event) use (&$held) {
        $held[] = [$event->permanently, $event->attributes['path'] ?? null, $event->content()?->id];
    });

    expect($this->told)->toBe(['Created item', 'Published item', 'Created media'])
        ->and(($this->since)(fn () => $item->update(['is_active' => false])))->toBe(['Updated item', 'Unpublished item']);

    $file->delete();
    $this->artisan('creopse:purge-trashed-media', ['--force' => true])->assertSuccessful();

    expect($held)->toBe([[false, 'media/a.jpg', $file->id], [true, 'media/a.jpg', null]]);
});

it('tells nothing of what is cancelled', function () use ($article) {
    try {
        DB::transaction(function () use ($article) {
            $article();
            throw new Exception('No');
        });
    } catch (Exception) {
    }

    expect($this->told)->toBe([]);
});

it('saves the content even when a plugin that follows it breaks', function () use ($article) {
    app(PluginManager::class)->addHook(ContentCreatedEvent::class, fn () => throw new Exception('Broken plugin'));

    expect($article()->exists)->toBeTrue()
        ->and(unserialize(serialize(new ContentPublishedEvent('article', 3)))->id)->toBe(3);
});

it('gives the event to a listener class of a plugin', function () {
    $listener = new class
    {
        public static array $told = [];

        public function handle(ContentCreatedEvent $event): void
        {
            self::$told[] = $event->id;
        }
    };
    app(PluginManager::class)->addHook(ContentCreatedEvent::class, $listener::class);
    app(PluginManager::class)->addHook(ContentCreatedEvent::class, [$listener::class, 'handle']);

    event(new ContentCreatedEvent(ContentCreatedEvent::PAGE, 4));

    expect($listener::$told)->toBe([4, 4]);
});
