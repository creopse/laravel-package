<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\ContentVersion;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

function pageEditor(): void
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
    Sanctum::actingAs($user, ['*']);
}

/** The page at /about, whose menu item is named "About us" */
function aboutPage(?array $seo = null, array $item = []): Page
{
    AppInformation::updateOrCreate(['key' => 'name'], ['value' => 'My site']);
    AppInformation::updateOrCreate(['key' => 'description'], ['value' => '{"en":"All about the site"}']);
    $page = Page::create(['name' => 'About', 'title' => '{"en":"About"}', 'seo' => $seo]);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);
    MenuItem::create(['title' => '{"en":"About us"}', 'path' => '/about', 'menu_id' => $menu->id, 'page_id' => $page->id, ...$item]);
    Route::middleware(HandleInertiaRequests::class)->get('/about', [DynamicPageController::class, 'getPage']);

    return $page;
}

function metaOf($test, string $path = '/about'): array
{
    $props = $test->get($path, ['X-Inertia' => 'true'])->assertOk()->json('props');

    return [...$props['defaultMeta'], ...($props['meta'] ?? [])];
}

it('uses the texts and the image of the page', function () {
    aboutPage(['title' => '{"en":"Who we are","fr":"Qui sommes-nous"}', 'description' => '{"en":"Our team\nand our story"}', 'image' => 'images/the team.jpg']);

    $meta = metaOf($this);
    expect($meta['title'])->toBe('Who we are')
        ->and($meta['description'])->toBe('Our team and our story')
        ->and($meta['image'])->toStartWith('http')->toEndWith('/images/the%20team.jpg')
        ->and($meta['favicon'])->not->toBe($meta['image']);

    app()->setLocale('fr');
    expect(metaOf($this)['title'])->toBe('Qui sommes-nous');
});

it('keeps the automatic values where nothing is set', function (?array $seo) {
    aboutPage($seo);
    $meta = metaOf($this);

    expect($meta['title'])->toBe('About us - My site')
        ->and($meta['description'])->toBe('All about the site')
        ->and($meta['image'])->toBe($meta['favicon']);
})->with([[null], [['title' => '{"en":"","fr":" "}', 'description' => '', 'image' => null]]]);

it('keeps the full address of an image kept elsewhere', function () {
    aboutPage(['image' => 'https://cdn.test/a.jpg']);

    expect(metaOf($this)['image'])->toBe('https://cdn.test/a.jpg');
});

it('keeps the title of an address that leads to one section', function () {
    aboutPage(['title' => '{"en":"Who we are"}', 'description' => '{"en":"Our team"}'], ['section_key' => 'team__default']);
    $meta = metaOf($this);

    expect($meta['title'])->toBe('About us - My site')->and($meta['description'])->toBe('Our team');
});

it('lets an article speak for itself, and completes what it lacks', function () {
    $page = Page::create(['name' => 'Article', 'title' => 'Article', 'seo' => ['title' => 'Any article', 'description' => 'Our news', 'image' => 'news.jpg']]);
    Permalink::create(['path_prefix' => '/news', 'content_type' => 'news-article', 'content_param' => 'slug', 'page_id' => $page->id]);
    Route::middleware(HandleInertiaRequests::class)->get('/news/{id}', [DynamicPageController::class, 'getContentPage']);
    $add = fn (string $title, array $values = []) => NewsArticle::create(['title' => json_encode(['en' => $title]), 'status' => 3, 'published_at' => now()->subDay(), ...$values]);

    $full = metaOf($this, '/news/'.$add('Full', ['summary' => '{"en":"A summary"}', 'featured_image' => 'own.jpg'])->slug);
    expect($full['title'])->toStartWith('Full - ')
        ->and($full['description'])->toBe('A summary')
        ->and($full['image'])->toEndWith('/own.jpg');

    $html = view('creopse::head', ['page' => ['props' => $this->get('/news/'.$add('Bare')->slug, ['X-Inertia' => 'true'])->json('props')]])->render();
    expect($html)->toContain('<meta name="description" content="Our news" />')
        ->toContain('/news.jpg" />')
        ->toContain('property="og:title" content="Bare - ');
});

it('saves the settings, and forgets the empty ones', function () {
    pageEditor();
    $page = Page::create(['name' => 'About', 'title' => '{"en":"About"}']);
    $url = "/api/pages/{$page->slug}";

    $this->putJson($url, ['seo' => ['title' => '{"en":"Who we are"}', 'description' => '{"en":""}', 'image' => '']])
        ->assertOk()
        ->assertJsonPath('data.seo', ['title' => '{"en":"Who we are"}', 'description' => null, 'image' => null]);
    expect($page->fresh()->title)->toBe('{"en":"About"}');

    // Another change leaves them as they are
    $this->putJson($url, ['title' => '{"en":"About"}'])->assertOk()->assertJsonPath('data.seo.title', '{"en":"Who we are"}');

    $this->putJson($url, ['seo' => ['title' => '{"en":""}']])->assertOk()->assertJsonPath('data.seo', null);
    expect(Page::whereNull('seo')->count())->toBe(1);

    $this->postJson('/api/pages', ['name' => 'New', 'title' => 'New', 'seo' => ['image' => 'a.jpg']])
        ->assertCreated()->assertJsonPath('data.seo.image', 'a.jpg');
});

it('refuses what is not a setting', function (mixed $seo) {
    pageEditor();
    $page = Page::create(['name' => 'About', 'title' => 'About']);

    $this->putJson("/api/pages/{$page->slug}", ['seo' => $seo])->assertStatus(422)->assertJsonPath('errorCode', 'form/invalid_data');
    expect($page->fresh()->seo)->toBeNull();
})->with(['text' => ['x'], 'unknown key' => [['robots' => 'noindex']], 'list' => [['title' => ['en' => 'x']]]]);

it('keeps them in the history of the page, and puts them back', function () {
    pageEditor();
    $page = Page::create(['name' => 'About', 'title' => '{"en":"About"}']);
    $save = fn (string $title) => $this->putJson("/api/pages/{$page->slug}", ['seo' => ['title' => json_encode(['en' => $title])]])->assertOk();

    $save('First');
    $save('Second');
    $first = ContentVersion::where('type', 'page')->orderBy('id')->get()->firstWhere('state.seo.title', '{"en":"First"}');

    $changes = collect($this->getJson("/api/content-versions/page/{$page->id}/{$first->id}")->assertOk()->json('data'));
    expect($changes->map(fn ($change) => [$change['field'], $change['lang'], $change['before'], $change['after']])->all())
        ->toBe([['seoTitle', 'en', 'Second', 'First']]);

    $this->postJson("/api/content-versions/page/{$page->id}/{$first->id}/restore")->assertOk();
    expect($page->fresh()->seoText('title'))->toBe('First');
});

it('leaves them alone when an older version, kept before they existed, is put back', function () {
    pageEditor();
    $page = Page::create(['name' => 'About', 'title' => '{"en":"About"}']);
    $url = "/api/pages/{$page->slug}";
    $this->putJson($url, ['title' => '{"en":"About"}', 'content' => 'x'])->assertOk();

    foreach (ContentVersion::all() as $version) {
        $version->update(['state' => array_diff_key($version->state, ['seo' => 1])]);
    }
    $count = ContentVersion::count();
    expect($this->getJson("/api/content-versions/page/{$page->id}")->json('data.0.isCurrent'))->toBeTrue();
    $this->putJson($url, ['seo' => ['title' => 'Kept']])->assertOk();

    // The change only: the page as it was is known already
    expect(ContentVersion::count())->toBe($count + 1);

    $this->postJson("/api/content-versions/page/{$page->id}/".ContentVersion::min('id').'/restore')->assertOk();
    expect($page->fresh()->seoText('title'))->toBe('Kept');
});

it('hides a page from the search engines, without hiding it from the visitors', function () {
    $page = aboutPage(['noindex' => true]);
    $listed = fn () => str_contains((string) $this->get('/sitemap.xml')->getContent(), '/about<');

    $this->get('/about', ['X-Inertia' => 'true'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    expect($listed())->toBeFalse();
    // A forbidden address is never read: its header would not be seen
    expect($this->get('/robots.txt')->getContent())->toContain("Disallow:\n");

    $page->update(['seo' => null]);
    $this->get('/about', ['X-Inertia' => 'true'])->assertOk()->assertHeaderMissing('X-Robots-Tag');
    expect($listed())->toBeTrue();
});

it('hides the contents shown by a hidden page', function () {
    $hidden = Page::create(['name' => 'Article', 'title' => 'Article', 'seo' => ['noindex' => true]]);
    $shown = Page::create(['name' => 'Post', 'title' => 'Post']);
    Permalink::create(['path_prefix' => '/news', 'content_type' => 'news-article', 'content_param' => 'slug', 'page_id' => $hidden->id]);
    Route::middleware(HandleInertiaRequests::class)->get('/news/{id}', [DynamicPageController::class, 'getContentPage']);
    $article = NewsArticle::create(['title' => '{"en":"Secret"}', 'status' => 3, 'published_at' => now()->subDay()]);

    $this->get("/news/{$article->slug}", ['X-Inertia' => 'true'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    expect($this->get('/sitemap.xml')->getContent())->not->toContain($article->slug);

    // Another address of the same contents takes its place
    Permalink::create(['path_prefix' => '/blog', 'content_type' => 'news-article', 'content_param' => 'slug', 'page_id' => $shown->id]);
    expect($this->get('/sitemap.xml')->getContent())->toContain("/blog/{$article->slug}<");
});

it('saves that a page is hidden, and keeps it in the history', function () {
    pageEditor();
    $page = Page::create(['name' => 'About', 'title' => '{"en":"About"}']);
    $url = "/api/pages/{$page->slug}";

    $this->putJson($url, ['seo' => ['noindex' => true]])->assertOk()->assertJsonPath('data.seo.noindex', true);
    $this->putJson($url, ['seo' => ['noindex' => 'maybe']])->assertStatus(422);
    $this->putJson($url, ['seo' => ['noindex' => false]])->assertOk()->assertJsonPath('data.seo', null);

    $hidden = ContentVersion::where('type', 'page')->get()->firstWhere('state.seo.noindex', true);
    $changes = $this->getJson("/api/content-versions/page/{$page->id}/{$hidden->id}")->assertOk()->json('data');
    expect($changes)->toHaveCount(1)->and($changes[0])->toMatchArray(['field' => 'seoNoindex', 'before' => false, 'after' => true]);

    $this->postJson("/api/content-versions/page/{$page->id}/{$hidden->id}/restore")->assertOk();
    expect($page->fresh()->isHiddenFromSearch())->toBeTrue();
});
