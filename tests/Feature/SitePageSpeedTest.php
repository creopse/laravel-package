<?php

use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Http\Middleware\LogSessionHistory;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** Counts its calls instead of asking the outside services */
class FakeLocator extends LogSessionHistory
{
    public static array $asked = [];

    protected function locate(string $ip): array|string
    {
        self::$asked[] = $ip;

        return ['iso' => 'BJ'];
    }
}

function visitFrom(string $ip, array $server = []): void
{
    $request = Request::create('/', server: ['REMOTE_ADDR' => $ip, ...$server]);
    $visits = new FakeLocator;

    $response = $visits->handle($request, function () {
        expect(FakeLocator::$asked)->toBe([]);

        return response('page');
    });
    // The kernel builds the middleware again to end the request
    (new FakeLocator)->terminate($request, $response);
}

function sitePage(int $count): void
{
    $home = Page::create(['name' => 'Home', 'title' => 'Home']);
    $other = Page::create(['name' => 'Other', 'title' => 'Other']);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);

    foreach (range(1, $count) as $i) {
        $section = Section::create(['name' => "s$i", 'title' => "S$i"]);
        $link = ['section_id' => $section->id, 'link_id' => 'default', 'data_source_page_id' => $other->id, 'data_source_link_id' => 'default', 'settings' => []];

        PageSection::create(['page_id' => $home->id, 'data' => ['text' => 'own'], ...$link]);
        PageSection::create(['page_id' => $other->id, 'data' => ['text' => "shared $i"], ...$link]);

        MenuItem::create([
            'title' => "Item $i",
            'menu_id' => $menu->id,
            'page_id' => $home->id,
            'path' => $i === 1 ? '/speed' : "/other-$i",
            'position' => $i,
            'content_type' => 'news-category',
            'content_id' => NewsCategory::create(['name' => "Category $i"])->id,
        ]);
    }

    Route::middleware(HandleInertiaRequests::class)->get('/speed', [DynamicPageController::class, 'getPage']);
}

beforeEach(fn () => FakeLocator::$asked = []);

it('locates a new visitor once the page is sent', function () {
    visitFrom('8.8.8.8');

    expect(FakeLocator::$asked)->toBe(['8.8.8.8'])
        ->and(UserSession::sole()->location_data)->toBe(['iso' => 'BJ']);
});

it('does not locate again an address it knows', function () {
    visitFrom('8.8.8.8');
    UserSession::query()->update(['last_activity' => now()->subDay()]);
    FakeLocator::$asked = [];

    visitFrom('8.8.8.8');

    expect(FakeLocator::$asked)->toBe([])
        ->and(UserSession::count())->toBe(2)
        ->and(UserSession::latest('id')->first()->location_data)->toBe(['iso' => 'BJ']);
});

it('records a visit whose browser has a very long name', function () {
    visitFrom('8.8.8.8', ['HTTP_USER_AGENT' => str_repeat('a', 400)]);

    expect(strlen(UserSession::sole()->user_agent))->toBe(255);
});

it('locates the visitors of the real routes too', function () {
    app()->bind(LogSessionHistory::class, FakeLocator::class);

    $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/api/menus')->assertOk();

    expect(FakeLocator::$asked)->toBe(['8.8.8.8']);
});

it('loads a long page with as many queries as a short one', function () {
    $queries = function () {
        // Each visit reads the settings again
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/speed', ['X-Inertia' => 'true'])->assertOk();

        return count(DB::getQueryLog());
    };

    sitePage(2);
    $short = $queries();

    foreach ([MenuItem::class, Menu::class, PageSection::class, Section::class, Page::class] as $model) {
        $model::query()->delete();
    }
    sitePage(8);

    expect($queries())->toBe($short);
});

it('shows each section with the data of its source, and each menu item with its content', function () {
    sitePage(3);

    $props = $this->get('/speed', ['X-Inertia' => 'true'])->assertOk()->json('props');

    expect(data_get($props, 'pageData.sections.*.pivot.data.text'))->toBe(['shared 1', 'shared 2', 'shared 3'])
        ->and(data_get($props, 'menus.0.items.*.content.name'))->toBe(['Category 1', 'Category 2', 'Category 3']);
});

it('compresses the answers of the API, still in camel case', function () {
    foreach (range(1, 30) as $i) {
        Menu::create(['name' => "menu-$i", 'title' => "Menu $i"]);
    }

    $response = $this->get('/api/menus', ['Accept-Encoding' => 'gzip, br'])->assertOk()->assertHeader('Content-Encoding', 'gzip');

    expect(json_decode(gzdecode($response->getContent()), true)['data'][0])->toHaveKey('createdAt')
        ->and($response->headers->all('vary'))->toContain('Accept-Encoding');
});

it('leaves the answers alone when the browser does not ask for compression', function () {
    $this->get('/api/menus')->assertOk()->assertHeaderMissing('Content-Encoding');
});
