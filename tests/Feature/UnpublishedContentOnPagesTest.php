<?php

// SEC: menus are sent with every page. They used to carry the whole article
// or content item they lead to, unpublished ones and the e-mail of the
// author included. The page of a draft also gave its title and summary.

use Creopse\Creopse\Enums\ContentType;
use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->page = Page::create(['name' => 'Home', 'title' => 'Home']);
    $this->author = User::factory()->create(['email' => 'author@example.test']);
});

function pageArticle(array $attributes = []): NewsArticle
{
    return NewsArticle::create(array_merge([
        'title' => json_encode(['en' => 'Article title']),
        'slug' => 'article',
        'summary' => json_encode(['en' => 'Article summary']),
        'content' => 'Article body',
        'status' => NewsArticleStatus::PUBLISHED->value,
        'author_id' => test()->author->id,
    ], $attributes));
}

function menuLeadingTo(ContentType $type, int $id): MenuItem
{
    return MenuItem::create([
        'title' => 'Entry',
        'path' => '/entry',
        'menu_id' => Menu::create(['name' => 'main', 'title' => 'Main'])->id,
        'page_id' => test()->page->id,
        'content_type' => $type->value,
        'content_id' => $id,
        'is_active' => true,
    ]);
}

function visitEntry()
{
    Route::get('/entry', [DynamicPageController::class, 'getPage'])->middleware(HandleInertiaRequests::class);

    return test()->withHeader('X-Inertia', 'true')->get('/entry')->assertOk();
}

dataset('unpublished', [
    'draft' => [['status' => NewsArticleStatus::DRAFT->value]],
    'scheduled' => [fn () => ['published_at' => now()->addDay()]],
]);

it('answers 404 for an unpublished article', function (array $attributes) {
    pageArticle($attributes);
    Permalink::create([
        'path_prefix' => '/news',
        'content_type' => PermalinkContentType::NEWS_ARTICLE->value,
        'content_param' => 'slug',
        'page_id' => $this->page->id,
    ]);
    Route::get('/news/{id}', [DynamicPageController::class, 'getContentPage']);

    $response = $this->withHeader('X-Inertia', 'true')->get('/news/article')->assertNotFound();
    expect($response->getContent())->not->toContain('Article title')->not->toContain('Article summary');

    NewsArticle::query()->update(['status' => NewsArticleStatus::PUBLISHED->value, 'published_at' => now()->subDay()]);

    $this->get('/news/article')->assertOk()->assertJsonPath('props.article.slug', 'article');
})->with('unpublished');

it('leaves unpublished articles out of the menus', function (array $attributes) {
    $article = pageArticle($attributes);
    menuLeadingTo(ContentType::NEWS_ARTICLE, $article->id);

    // The sites fail to render a link whose content is null
    expect(visitEntry()->assertJsonPath('props.menus.0.items.0.content', ['id' => $article->id])->getContent())->not->toContain('Article body');
    expect($this->getJson('/api/menu/items')->assertOk()->getContent())->not->toContain('Article body');
})->with('unpublished');

it('leaves inactive content items out of the menus', function () {
    $item = ContentModelItem::create([
        'content_model_id' => ContentModel::create(['name' => 'guides', 'title' => 'Guides'])->id,
        'title' => 'Hidden guide',
        'is_active' => false,
    ]);
    menuLeadingTo(ContentType::CONTENT_MODEL, $item->id);

    visitEntry()->assertJsonPath('props.menus.0.items.0.content', [
        'id' => $item->id,
        'contentModelId' => $item->content_model_id,
    ]);

    $item->update(['is_active' => true]);

    visitEntry()->assertJsonPath('props.menus.0.items.0.content.id', $item->id);
});

it('gives published articles to the menus without the contact details of the author', function () {
    menuLeadingTo(ContentType::NEWS_ARTICLE, pageArticle()->id);

    $page = visitEntry()
        ->assertJsonPath('props.menus.0.items.0.content.slug', 'article')
        ->assertJsonPath('props.menus.0.items.0.content.author.firstname', $this->author->firstname);
    $api = $this->getJson('/api/menu/items')->assertOk()->assertJsonPath('data.0.content.slug', 'article');

    expect($page->getContent())->not->toContain('author@example.test');
    expect($api->getContent())->not->toContain('author@example.test');
});

it('still gives draft contents to the menu editor', function () {
    menuLeadingTo(ContentType::NEWS_ARTICLE, pageArticle(['status' => NewsArticleStatus::DRAFT->value])->id);
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
    Sanctum::actingAs($editor, ['*']);

    $this->getJson('/api/menu/items')->assertOk()->assertJsonPath('data.0.content.slug', 'article');
});

it('ignores an unknown content type on the 404 page', function () {
    menuLeadingTo(ContentType::NEWS_ARTICLE, pageArticle(['status' => NewsArticleStatus::DRAFT->value])->id);
    MenuItem::query()->update(['content_type' => 'unknown']);

    $this->withHeader('X-Inertia', 'true')->get('/missing-page')->assertNotFound()->assertJsonPath('component', 'NotFound');
});
