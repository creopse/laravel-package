<?php

use Carbon\CarbonImmutable;
use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;

// As in the sites, whose models give immutable dates
beforeEach(fn () => Date::use(CarbonImmutable::class));
afterEach(fn () => Date::useDefault());

function seoArticle(string $title, array $values = []): NewsArticle
{
    return NewsArticle::create([
        'title' => json_encode(['en' => $title]),
        'status' => NewsArticleStatus::PUBLISHED->value,
        'published_at' => now()->subDay(),
        ...$values,
    ]);
}

function seoPermalink(string $prefix, string $type, string $param = 'slug', ?int $contentId = null): Permalink
{
    $page = Page::create(['name' => $prefix, 'title' => $prefix]);

    return Permalink::create(['path_prefix' => $prefix, 'content_type' => $type, 'content_param' => $param, 'content_id' => $contentId, 'page_id' => $page->id]);
}

/** @return array<int, string> */
function sitemapUrls($test): array
{
    $response = $test->get('/sitemap.xml')->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('application/xml');
    $xml = simplexml_load_string($response->getContent());

    return array_map(fn ($url) => str_replace(url('/'), '', (string) $url->loc), iterator_to_array($xml->url, false));
}

function headOf(array $props): string
{
    return view('creopse::head', ['page' => ['props' => $props]])->render();
}

it('lists the pages of the menus once', function () {
    $page = Page::create(['name' => 'Home', 'title' => 'Home']);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);
    $item = fn (array $values) => MenuItem::create(['title' => 'Item', 'menu_id' => $menu->id, 'page_id' => $page->id, ...$values]);

    $item(['path' => '/']);
    $item(['path' => '/about & co']);
    $item(['path' => '/']);
    $item(['path' => '/off', 'is_active' => false]);
    $item(['path' => '/#contact']);
    $item(['path' => '/no-page', 'page_id' => null]);
    $item(['path' => '/away', 'target_type' => 'external-link']);

    expect(sitemapUrls($this))->toBe(['', '/about & co']);
});

it('lists the contents a visitor can read, under their first permalink', function () {
    seoPermalink('/news', 'news-article');
    seoPermalink('/blog', 'news-article');
    seoPermalink('/category', 'news-category');
    seoPermalink('/tag', 'news-tag');

    $read = seoArticle('Read me');
    seoArticle('Draft', ['status' => NewsArticleStatus::DRAFT->value]);
    seoArticle('Tomorrow', ['published_at' => now()->addDay()]);
    NewsCategory::create(['name' => 'Life', 'slug' => 'life']);
    NewsCategory::create(['name' => 'Off', 'slug' => 'off', 'is_active' => false]);
    $read->tags()->attach($used = NewsTag::create(['name' => 'Used', 'slug' => 'used']));
    NewsTag::create(['name' => 'Unused', 'slug' => 'unused']);

    expect(sitemapUrls($this))->toBe(["/news/{$read->slug}", "/category/{$read->categories()->getRelated()->where('is_active', true)->value('slug')}", "/tag/{$used->slug}"]);
});

it('lists the items of a content model by the parameter of its permalink', function () {
    $model = ContentModel::create(['name' => 'projects', 'title' => 'Projects', 'slug' => 'projects']);
    $other = ContentModel::create(['name' => 'others', 'title' => 'Others', 'slug' => 'others']);
    Permalink::query()->delete();
    seoPermalink('/projects', 'content-model', 'ref', $model->id);
    seoPermalink('/others', 'content-model', 'id', $other->id);

    ContentModelItem::create(['content_model_id' => $model->id, 'content_model_data' => ['index' => ['ref' => 'a b']]]);
    ContentModelItem::create(['content_model_id' => $model->id, 'content_model_data' => ['index' => []]]);
    ContentModelItem::create(['content_model_id' => $model->id, 'content_model_data' => ['index' => ['ref' => 'off']], 'is_active' => false]);
    $item = ContentModelItem::create(['content_model_id' => $other->id]);

    expect(sitemapUrls($this))->toBe(['/projects/a%20b', "/others/{$item->id}"]);
});

it('gives the address of the sitemap in robots.txt', function () {
    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('sitemap.xml'));
});

it('describes an article from its text when it has no summary', function () {
    seoPermalink('/news', 'news-article');
    $article = seoArticle('Read me', ['content' => json_encode(['en' => '<p>First &amp; best.</p><p>'.str_repeat('word ', 100).'</p>'])]);
    Route::get('/news/{id}', [DynamicPageController::class, 'getContentPage']);

    $meta = $this->get("/news/{$article->slug}", ['X-Inertia' => 'true'])->assertOk()->json('props.meta');

    expect($meta['description'])->toStartWith('First & best. word')->toEndWith('…')
        ->and(mb_strlen($meta['description']))->toBeLessThanOrEqual(201)
        ->and($meta['type'])->toBe('article')
        ->and($meta['publishedAt'])->not->toBeEmpty();
});

it('gives each page of a category its own canonical address', function () {
    seoPermalink('/category', 'news-category');
    $category = NewsCategory::create(['name' => 'Life', 'slug' => 'life']);
    Route::get('/category/{id}', [DynamicPageController::class, 'getContentPage']);
    $url = fn (string $query) => $this->get("/category/{$category->slug}{$query}", ['X-Inertia' => 'true'])->json('props.meta.url');

    expect($url('?utm_source=x'))->toBe(url("/category/{$category->slug}"))
        ->and($url('?page=2'))->toBe(url("/category/{$category->slug}?page=2"));
});

it('presents an article to the search engines without letting its title out of the tag', function () {
    $html = headOf([
        'meta' => ['title' => 'T - Site', 'headline' => '</script><script>alert(1)', 'type' => 'article', 'url' => 'https://a.test/x', 'description' => '', 'author' => 'Ada', 'publishedAt' => '2026-01-02T00:00:00+00:00'],
        'defaultMeta' => ['title' => 'Site', 'description' => 'About the site', 'image' => 'https://a.test/i.png'],
    ]);

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $found);
    $data = json_decode($found[1], true);

    expect($data['@type'])->toBe('Article')
        ->and($data['headline'])->toBe('</script><script>alert(1)')
        ->and($data['author']['name'])->toBe('Ada')
        ->and($html)->not->toContain('<script>alert')
        ->toContain('content="About the site"')
        ->toContain('property="og:type" content="article"');
});

it('presents the home page as the site, and nothing special elsewhere', function () {
    $home = ['appInformation' => [['key' => 'name', 'value' => 'My site']], 'defaultMeta' => ['title' => 'Home', 'url' => url('/')]];

    expect(headOf($home))->toContain('"@type":"WebSite","name":"My site"')
        ->and(headOf(['defaultMeta' => ['title' => 'About', 'url' => url('/about')]]))->not->toContain('ld+json')
        ->and(headOf(['editor' => true, 'defaultMeta' => ['title' => 'x', 'url' => url('/e')]]))->toContain('noindex')
        ->and(trim(headOf([])))->toBe('');
});

it('links the feed to the articles, even without an author', function () {
    seoPermalink('/news', 'news-article');
    $article = seoArticle('Read me');

    $item = $article->fresh()->toFeedItem();
    $item->validate();

    expect($item->link)->toBe(url("/news/{$article->slug}"))
        ->and($item->authorName)->toBe(config('app.name'));
});
