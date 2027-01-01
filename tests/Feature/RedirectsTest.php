<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\MissingPage;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Redirect;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Redirects;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // The page that each site has
    $this->views = sys_get_temp_dir().'/creopse-views-'.uniqid();
    File::ensureDirectoryExists($this->views);
    File::put($this->views.'/app.blade.php', 'page');
    View::addLocation($this->views);
});
afterEach(fn () => File::deleteDirectory($this->views));

function redirectFrom(string $source, string $target, bool $permanent = true): Redirect
{
    return Redirect::create(['source' => $source, 'target' => $target, 'is_permanent' => $permanent]);
}

function contentManager(PermissionList ...$permissions): void
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions ?: [PermissionList::MANAGE_CONTENT]));
    Sanctum::actingAs($user, ['*']);
}

it('compares the addresses whatever the way they are written', function (string $address, string $expected) {
    expect(Redirects::normalize($address))->toBe($expected);
})->with([
    ['old', '/old'],
    [' /old/ ', '/old'],
    ['https://site.com/old/page?id=3#top', '/old/page?id=3'],
    ['https://site.com', '/'],
    ['/%C3%A9t%C3%A9', '/été'],
    ["/\xE9t\xE9", '/été'],
    ['//evil.com//a', '/evil.com/a'],
    ['/\\evil.com', '/evil.com'],
    ['/blog/*', '/blog/*'],
]);

it('sends an old address to the new one', function () {
    redirectFrom('/old page', '/new');
    redirectFrom('/summer', 'https://shop.test/sale', permanent: false);

    $response = $this->get('/Old%20page/?utm_source=mail')->assertRedirect(url('/new?utm_source=mail'))->assertStatus(301);
    expect($response->headers->get('Cache-Control'))->toContain('max-age=3600');
    $this->get('/summer')->assertRedirect('https://shop.test/sale')->assertStatus(302);

    expect(Redirect::pluck('hits')->all())->toEqual([1, 1])
        ->and(Redirect::first()->last_used_at)->not->toBeNull()
        ->and(MissingPage::count())->toBe(0);
});

it('follows the most precise redirect', function () {
    redirectFrom('/blog/*', '/news/*');
    redirectFrom('/blog/2020/*', '/archives');
    redirectFrom('/blog/2020/best', '/best#list');
    redirectFrom('/page.php', '/pages');
    redirectFrom('/page.php?id=3', '/team');

    $this->get('/blog/a/été b?x=1')->assertRedirect(url('/news/a/%C3%A9t%C3%A9%20b?x=1'));
    $this->get('/blog/2020/other')->assertRedirect(url('/archives'));
    $this->get('/blog/2020/best?x=1')->assertRedirect(url('/best?x=1#list'));
    $this->get('/page.php?id=3')->assertRedirect(url('/team'));
    $this->get('/page.php?id=4')->assertRedirect(url('/pages?id=4'));
    $this->get('/blog')->assertNotFound();
});

it('never sends to another site what follows the address', function () {
    redirectFrom('/blog/*', '/*');

    foreach (['/blog//evil.com', '/blog/%2F%2Fevil.com', '/blog/%5C%5Cevil.com', '/blog/http://evil.com'] as $address) {
        expect($this->get($address)->headers->get('Location'))->toStartWith(url('/').'/');
    }
});

it('leaves the pages that exist, the API and the forms alone', function () {
    Route::get('/about', fn () => 'about');
    redirectFrom('/about', '/new');
    redirectFrom('/api/*', '/new');
    redirectFrom('/old', '/new');

    $this->get('/about')->assertOk();
    $this->getJson('/api/nothing')->assertNotFound();
    expect($this->post('/old')->isRedirect())->toBeFalse();
    expect(MissingPage::count())->toBe(0);
});

it('redirects a content that is no longer there', function () {
    Route::get('/article/{id}', fn () => abort(404));
    redirectFrom('/article/3', '/new');

    $this->get('/article/3')->assertRedirect(url('/new'));
});

it('lets the browser leave the site from a page loaded by a script', function () {
    redirectFrom('/out', 'https://shop.test/');
    redirectFrom('/in', '/new');

    $this->get('/out', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://shop.test/');
    $this->get('/in', ['X-Inertia' => 'true'])->assertRedirect(url('/new'));
});

it('keeps the addresses that lead to nothing', function () {
    $this->get('/gone?email=ann@example.com', ['Referer' => 'https://blog.test/post?token=1'])->assertNotFound();
    $this->get('/Gone/')->assertNotFound();
    $this->get('/été')->assertNotFound();
    $this->get('/ete')->assertNotFound();

    $page = MissingPage::first();
    expect(MissingPage::pluck('path')->all())->toEqual(['/gone', '/été', '/ete'])
        ->and($page->hits)->toBe(2)
        ->and($page->referer)->toBe('https://blog.test/post');
});

it('does not keep what the robots try', function () {
    foreach (['/.env', '/a/.git/config', '/wp-login.php', '/wp-admin/x', '/wp-content/plugins/a.php', '/xmlrpc.php', '/dump.sql', '/build/assets/app-1.js'] as $address) {
        $this->get($address)->assertNotFound();
    }
    expect(MissingPage::count())->toBe(0);

    // The addresses of an older site
    foreach (['/contact.php', '/wp-content/uploads/menu.pdf', '/vendors'] as $address) {
        $this->get($address);
    }
    expect(MissingPage::count())->toBe(3);

    foreach (range(1, 30) as $i) {
        $this->get("/random-$i");
    }
    expect(MissingPage::count())->toBe(20);
});

it('makes room for a new address in place of the least asked for', function () {
    MissingPage::insert(array_map(fn ($i) => [
        'path' => "/p$i", 'path_hash' => Redirects::hash("/p$i"), 'hits' => $i === 7 ? 1 : 2, 'last_seen_at' => now(),
    ], range(1, 1000)));

    $this->get('/new-one')->assertNotFound();

    expect(MissingPage::count())->toBe(1000)
        ->and(MissingPage::where('path', '/p7')->exists())->toBeFalse()
        ->and(MissingPage::where('path', '/new-one')->exists())->toBeTrue();
});

it('forgets an address that nobody asks for any more', function () {
    MissingPage::create(['path' => '/a', 'last_seen_at' => now()->subDays(91)]);
    MissingPage::create(['path' => '/b', 'last_seen_at' => now()->subDays(89)]);

    $this->artisan('model:prune', ['--model' => [MissingPage::class]]);

    expect(MissingPage::pluck('path')->all())->toBe(['/b']);
});

it('still shows the page of an unknown address before the migrations', function () {
    Schema::drop('redirects');
    Schema::drop('missing_pages');

    $this->get('/gone')->assertNotFound();
});

it('saves a redirect, and forgets the missing pages it takes care of', function () {
    contentManager();
    foreach (['/old', '/blog/a', '/Blog/b', '/blogger', '/other'] as $path) {
        MissingPage::create(['path' => $path, 'last_seen_at' => now()]);
    }

    $id = $this->postJson('/api/redirects', ['source' => 'https://site.com/old/', 'target' => '/new'])
        ->assertCreated()
        ->assertJsonPath('data.source', '/old')
        ->assertJsonPath('data.isPermanent', true)
        ->assertJsonPath('data.pageExists', false)
        ->assertJsonMissingPath('data.sourceHash')
        ->json('data.id');
    $this->postJson('/api/redirects', ['source' => '/blog/*', 'target' => '/news/*', 'isPermanent' => false])->assertCreated();

    expect(MissingPage::pluck('path')->all())->toEqual(['/blogger', '/other']);

    $this->putJson("/api/redirects/$id", ['source' => '/old', 'target' => 'https://shop.test', 'isPermanent' => false])->assertOk();
    $this->getJson('/api/redirects')->assertJsonPath('data.1.target', 'https://shop.test')->assertJsonPath('data.1.isPermanent', false);

    $this->deleteJson("/api/redirects/$id")->assertOk();
    expect(Redirect::count())->toBe(1);
});

it('refuses a redirect that cannot work', function (array $redirect, string $code) {
    Route::get('/blog/index', fn () => 'blog');
    contentManager();
    redirectFrom('/a', '/b');

    $this->postJson('/api/redirects', $redirect)->assertStatus(422)->assertJsonPath('errorCode', $code);
    expect(Redirect::count())->toBe(1);
})->with([
    'no target' => [['source' => '/x'], 'form/invalid_data'],
    'script' => [['source' => '/x', 'target' => 'javascript:alert(1)'], 'form/invalid_data'],
    'other site in disguise' => [['source' => '/x', 'target' => '//evil.com'], 'form/invalid_data'],
    'home page' => [['source' => 'https://site.com/', 'target' => '/x'], 'redirect/source_refused'],
    'everything' => [['source' => '/*', 'target' => '/x'], 'redirect/source_refused'],
    'star in the middle' => [['source' => '/a/*/b', 'target' => '/x'], 'redirect/source_refused'],
    'known' => [['source' => '/A/', 'target' => '/x'], 'redirect/already_exists'],
    'itself' => [['source' => '/x', 'target' => '/X'], 'redirect/loop'],
    'back and forth' => [['source' => '/b', 'target' => '/a'], 'redirect/loop'],
    'longer each time' => [['source' => '/blog/*', 'target' => '/blog/new/*'], 'redirect/loop'],
]);

it('accepts a redirect to a page under its own address', function () {
    Route::get('/blog/index', fn () => 'blog');
    contentManager();

    $this->postJson('/api/redirects', ['source' => '/blog/*', 'target' => '/blog/index'])->assertCreated();
    $id = Redirect::first()->id;
    $this->putJson("/api/redirects/$id", ['source' => '/blog/*', 'target' => '/blog/index'])->assertOk();
    $this->postJson('/api/redirects', ['source' => '/blog/index', 'target' => '/x'])->assertCreated()->assertJsonPath('data.pageExists', true);
});

it('lists the missing pages, ignores them and starts again', function () {
    Route::get('/back', fn () => 'back');
    contentManager();
    $page = MissingPage::create(['path' => '/a', 'hits' => 2, 'last_seen_at' => now()]);
    MissingPage::create(['path' => '/b', 'hits' => 5, 'last_seen_at' => now()]);
    MissingPage::create(['path' => '/back', 'hits' => 9, 'last_seen_at' => now()]);

    expect($this->getJson('/api/missing-pages')->assertOk()->json('data.*.path'))->toBe(['/b', '/a']);

    $this->putJson("/api/missing-pages/{$page->id}", ['isIgnored' => true])->assertOk()->assertJsonPath('data.isIgnored', true);
    $this->deleteJson('/api/missing-pages')->assertOk();
    expect(MissingPage::pluck('path')->all())->toBe(['/a']);

    $this->deleteJson("/api/missing-pages/{$page->id}")->assertOk();
    expect(MissingPage::count())->toBe(0);
});

it('keeps them for those who manage the content', function (string $method, string $uri) {
    Redirect::forceCreate(['id' => 1, 'source' => '/a', 'target' => '/b']);
    MissingPage::forceCreate(['id' => 1, 'path' => '/c', 'last_seen_at' => now()]);

    $this->json($method, $uri)->assertUnauthorized();
    contentManager(PermissionList::VIEW_CONTENT);
    $this->json($method, $uri)->assertForbidden();
})->with([
    ['get', '/api/redirects'], ['post', '/api/redirects'], ['put', '/api/redirects/1'], ['delete', '/api/redirects/1'],
    ['get', '/api/missing-pages'], ['put', '/api/missing-pages/1'], ['delete', '/api/missing-pages/1'], ['delete', '/api/missing-pages'],
]);

it('takes the address of a page of the menus as an existing one', function () {
    $page = Page::create(['name' => 'Home', 'title' => 'Home']);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);
    MenuItem::create(['title' => 'Item', 'path' => '/team', 'menu_id' => $menu->id, 'page_id' => $page->id]);
    require __DIR__.'/../../routes/web/index.php';

    expect((new Redirects)->pageExists('/team'))->toBeTrue()
        ->and((new Redirects)->pageExists('/nothing'))->toBeFalse();
});
