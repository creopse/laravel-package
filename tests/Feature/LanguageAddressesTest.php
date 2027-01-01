<?php

use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\MissingPage;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Models\Redirect;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\AppSettingRules;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/** A site whose default language is French, with the pages "/", "/about" and "/category/…" */
function bilingualSite(bool $on = true): void
{
    AppSetting::updateOrCreate(['key' => 'languageAddresses'], ['value' => $on ? '1' : '0']);
    AppSetting::updateOrCreate(['key' => 'defaultLanguage'], ['value' => 'fr']);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);

    foreach (['/' => ['Accueil', 'Home'], '/about' => ['À propos', 'About us'], '/about#team' => ['Équipe', 'Team']] as $path => [$fr, $en]) {
        $title = json_encode(['fr' => $fr, 'en' => $en]);
        $page = Page::create(['name' => $en, 'title' => $title]);
        MenuItem::create(['title' => $title, 'path' => $path, 'menu_id' => $menu->id, 'page_id' => $page->id]);
    }
    $page = Page::create(['name' => 'Category', 'title' => 'Category']);
    Permalink::create(['path_prefix' => '/category', 'content_type' => 'news-category', 'content_param' => 'slug', 'page_id' => $page->id]);

    Route::middleware(HandleInertiaRequests::class)->group(function () {
        Route::get('/', [DynamicPageController::class, 'getPage']);
        Route::get('/about', [DynamicPageController::class, 'getPage']);
        Route::get('/category/{id}', [DynamicPageController::class, 'getContentPage']);
    });
}

function visitPage($test, string $path): array
{
    // A new visit: what the last one knew is forgotten
    app()->forgetScopedInstances();

    return $test->get($path, ['X-Inertia' => 'true'])->assertOk()->json();
}

it('changes nothing until it is asked for', function () {
    bilingualSite(false);

    $page = visitPage($this, '/about');

    expect($page['props']['siteLanguages'])->toBeNull()
        ->and($page['props']['menus'][0]['items'][1]['path'])->toBe('/about');
    $this->get('/en/about', ['X-Inertia' => 'true'])->assertNotFound();
});

it('shows each language at its own address', function () {
    bilingualSite();

    $french = visitPage($this, '/about?from=mail');
    expect($french['url'])->toBe('/about?from=mail')
        ->and($french['props']['appLocale'])->toBe('fr')
        ->and($french['props']['defaultMeta'])->toMatchArray(['url' => 'http://localhost/about'])
        ->and($french['props']['defaultMeta']['title'])->toStartWith('À propos')
        ->and($french['props']['siteLanguages'])->toBe(['current' => 'fr', 'default' => 'fr', 'available' => ['fr', 'en']]);

    $english = visitPage($this, '/en/about?from=mail');
    expect($english['url'])->toBe('/en/about?from=mail')
        ->and($english['props']['appLocale'])->toBe('en')
        ->and($english['props']['defaultMeta'])->toMatchArray(['url' => 'http://localhost/en/about'])
        ->and($english['props']['defaultMeta']['title'])->toStartWith('About us')
        ->and($english['props']['siteLanguages']['current'])->toBe('en');

    expect(visitPage($this, '/en')['props']['defaultMeta']['url'])->toBe('http://localhost/en')
        ->and(visitPage($this, '/')['props']['defaultMeta']['url'])->toBe('http://localhost');
});

it('keeps the language in the menus and the permalinks, for the site only', function () {
    bilingualSite();

    $props = visitPage($this, '/en')['props'];
    expect(array_column($props['menus'][0]['items'], 'path'))->toBe(['/en', '/en/about', '/en/about#team'])
        ->and($props['permalinks'][0]['pathPrefix'])->toBe('/en/category');

    $props = visitPage($this, '/')['props'];
    expect(array_column($props['menus'][0]['items'], 'path'))->toBe(['/', '/about', '/about#team']);

    app()->forgetScopedInstances();
    expect($this->getJson('/api/permalinks')->assertOk()->json('data.0.pathPrefix'))->toBe('/category');
});

it('opens a content in each language, and the links between the pages of a list', function () {
    bilingualSite();
    $category = NewsCategory::create(['name' => '{"fr":"Pains","en":"Breads"}', 'slug' => 'breads']);

    $props = visitPage($this, "/en/category/{$category->slug}?page=2")['props'];

    expect($props['meta']['title'])->toStartWith('Breads')
        ->and($props['meta']['url'])->toBe("http://localhost/en/category/{$category->slug}?page=2")
        ->and(json_encode($props['paginatedArticles']))->not->toContain('localhost\\/category');
});

it('has one address for the default language', function () {
    bilingualSite();

    $this->get('/fr/about?a=1')->assertStatus(301)->assertRedirect('http://localhost/about?a=1');
    app()->forgetScopedInstances();
    $this->get('/fr')->assertStatus(301)->assertRedirect('http://localhost/');
});

it('names the page in each language to the search engines', function () {
    bilingualSite();
    $page = visitPage($this, '/en/about');

    $head = view('creopse::head', ['page' => $page])->render();

    expect($head)->toContain('<link rel="canonical" href="http://localhost/en/about" />')
        ->toContain('<link rel="alternate" hreflang="fr" href="http://localhost/about" />')
        ->toContain('<link rel="alternate" hreflang="x-default" href="http://localhost/about" />')
        ->toContain('<link rel="alternate" hreflang="en" href="http://localhost/en/about" />')
        ->toContain('localStorage.setItem("Lang", "en")');

    expect(view('creopse::head', ['page' => [...$page, 'component' => 'NotFound']])->render())->not->toContain('hreflang');
});

it('lists the addresses of each language in the sitemap', function () {
    bilingualSite();
    app()->forgetScopedInstances();

    $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
    $addresses = array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false));

    expect($addresses)->toBe(['http://localhost', 'http://localhost/en', 'http://localhost/about', 'http://localhost/en/about'])
        ->and(count($xml->url[2]->children('xhtml', true)->link))->toBe(2);
});

it('leaves alone what is not a page, and the pages that the site made itself', function () {
    bilingualSite();
    Route::get('/en/press', fn () => 'press of the site');

    $this->get('/en/press')->assertOk()->assertSee('press of the site');

    foreach (['/en/api/menus', '/en/creopse', '/en/sitemap.xml', '/en/editor-page/s/home'] as $path) {
        app()->forgetScopedInstances();
        $this->get($path, ['X-Inertia' => 'true'])->assertNotFound();
    }
});

it('follows a redirect in the language of the visitor', function () {
    bilingualSite();
    Redirect::create(['source' => '/old', 'target' => '/about', 'is_permanent' => true]);
    Redirect::create(['source' => '/en/former', 'target' => '/en/about', 'is_permanent' => true]);
    Redirect::create(['source' => '/away', 'target' => 'https://example.com/x', 'is_permanent' => true]);

    foreach (['/old' => 'http://localhost/about', '/en/old' => 'http://localhost/en/about', '/en/former' => 'http://localhost/en/about', '/en/away' => 'https://example.com/x'] as $from => $to) {
        app()->forgetScopedInstances();
        $answer = $this->get($from, ['X-Inertia' => 'true']);

        // A script cannot follow a redirect to another site
        str_starts_with($to, 'http://localhost') ? $answer->assertRedirect($to) : $answer->assertHeader('X-Inertia-Location', $to);
    }

    app()->forgetScopedInstances();
    $this->get('/en/nowhere', ['X-Inertia' => 'true'])->assertNotFound();
    expect(MissingPage::pluck('path')->all())->toBe(['/nowhere']);
});

it('loads the page again at the same address after an update of the site', function () {
    bilingualSite();

    $this->get('/en/about', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'older'])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/en/about');
});

it('writes any address of the site in a language', function (string $address, string $language, string $expected) {
    bilingualSite();

    expect(app(SiteLanguages::class)->localize($address, $language))->toBe($expected);
})->with([
    ['/', 'en', '/en'],
    ['/en', 'fr', '/'],
    ['/?a=1', 'en', '/en?a=1'],
    ['/en#team', 'fr', '/#team'],
    ['/en/about', 'en', '/en/about'],
    ['/energy', 'en', '/en/energy'],
    ['http://localhost/about', 'en', 'http://localhost/en/about'],
    ['http://localhost.evil.test/about', 'en', 'http://localhost.evil.test/about'],
    ['https://example.com/about', 'en', 'https://example.com/about'],
]);

it('only accepts a language it knows', function () {
    expect(AppSettingRules::errors(['defaultLanguage' => 'de', 'languageAddresses' => 'maybe']))->toHaveKeys(['defaultLanguage', 'languageAddresses'])
        ->and(AppSettingRules::errors(['defaultLanguage' => 'en', 'languageAddresses' => '1']))->toBe([]);
});

it('tells the panel which language is the default one until it is chosen', function () {
    config(['app.locale' => 'en']);
    $user = User::factory()->create();
    $user->assignRole('super-admin');
    Sanctum::actingAs($user, ['*']);
    $default = fn () => collect($this->getJson('/api/app-settings')->assertOk()->json('data'))->where('key', 'defaultLanguage')->pluck('value')->all();

    expect($default())->toBe(['en']);

    AppSetting::updateOrCreate(['key' => 'defaultLanguage'], ['value' => 'fr']);
    app()->forgetScopedInstances();
    expect($default())->toBe(['fr']);
});
