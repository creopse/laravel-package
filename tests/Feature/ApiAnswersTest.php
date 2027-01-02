<?php

use Creopse\Creopse\Mail\CommonMail;
use Creopse\Creopse\Models\DataChange;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\UserDevice;
use Creopse\Creopse\Models\UserPlace;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

// Calls the routes that no other test calls: tests/TestCase.php compares each
// answer with openapi/openapi.json, so a changed answer fails here.

beforeEach(function () {
    Mail::fake();
    $this->user = User::factory()->create(['username' => 'root', 'phone' => '+22890112233'])->syncRoles(['super-admin']);
    Sanctum::actingAs($this->user, ['*']);
});

/**
 * Creates a content, then reads, lists, changes and deletes it
 */
function crudOf(string $path, array $body, array $change, bool $hasTrash = false, string $key = 'id'): void
{
    $id = test()->postJson("/api/$path", $body)->assertCreated()->json("data.$key");

    test()->getJson("/api/$path")->assertOk();
    test()->getJson("/api/$path/$id")->assertOk()->assertJsonPath("data.$key", $id);
    test()->putJson("/api/$path/$id", $change)->assertOk();

    foreach ($change as $field => $value) {
        expect(test()->getJson("/api/$path/$id")->json("data.$field"))->toBe($value);
    }

    test()->deleteJson("/api/$path/$id")->assertOk();
    test()->getJson("/api/$path/$id")->assertNotFound();

    if ($hasTrash) {
        test()->putJson("/api/$path/restore/$id")->assertOk();
        test()->getJson("/api/$path/$id")->assertOk();
        test()->deleteJson("/api/$path/$id")->assertOk();
        test()->deleteJson("/api/$path/force/$id")->assertOk();
        test()->putJson("/api/$path/restore/$id")->assertNotFound();
    }
}

it('answers as described for the menus', function () {
    crudOf('menu-settings', ['key' => 'logo', 'defaultValue' => 'a'], ['defaultValue' => 'b']);
    crudOf('menu-locations', ['name' => 'header'], ['name' => 'footer']);
    crudOf('menu-item-groups', ['name' => 'main'], ['name' => 'second']);
    crudOf('menu-item-types', ['name' => 'button'], ['name' => 'link']);
    crudOf('menus', ['name' => 'main', 'title' => 'Main'], ['title' => 'Menu']);

    $menu = $this->postJson('/api/menus', ['name' => 'main', 'title' => 'Main'])->json('data.id');
    crudOf('menu/items', ['menuId' => $menu, 'title' => 'Home', 'targetType' => 'external-link', 'position' => 0, 'isActive' => true, 'isVisible' => true], ['title' => 'Start']);
});

it('answers as described for the pages and the sections', function () {
    crudOf('sections', ['name' => 'hero', 'title' => 'Hero'], ['title' => 'Top'], key: 'slug');

    $section = $this->postJson('/api/sections', ['name' => 'hero', 'title' => 'Hero'])->json('data');
    $pages = array_map(fn (string $name) => $this->postJson('/api/pages', [
        'name' => $name,
        'title' => $name,
        'sectionsIds' => [$section['id']],
    ])->assertCreated()->json('data'), ['home', 'about']);

    $this->getJson("/api/pages/{$pages[0]['slug']}")->assertOk();
    $this->putJson('/api/pages/position', ['items' => [['id' => $pages[1]['id']], ['id' => $pages[0]['id']]]])->assertOk();
    expect(Page::orderBy('position')->pluck('name')->all())->toBe(['about', 'home']);

    $links = DB::table('page_section')->orderBy('page_id')->pluck('link_id', 'page_id');
    [$home, $about] = [$pages[0]['id'], $pages[1]['id']];

    $this->putJson("/api/sections/{$section['slug']}", [
        'dataSourcePageId' => $home,
        'dataSourceLinkId' => $links[$home],
        'data' => ['index' => ['title' => 'Hello']],
    ])->assertOk();
    $this->putJson("/api/sections/{$section['slug']}/copy-data", ['fromPageId' => $home, 'fromLinkId' => $links[$home], 'toPageId' => $about, 'toLinkId' => $links[$about]])->assertOk();
    $this->putJson("/api/sections/{$section['slug']}/duplicate", ['pageId' => $home, 'linkId' => $links[$home]])->assertOk();
    $this->putJson("/api/sections/{$section['slug']}/data-source-page", ['pageId' => $about, 'linkId' => $links[$about], 'sourcePageId' => $home, 'sourceLinkId' => $links[$home]])->assertOk();

    $this->getJson("/api/section-data/{$section['slug']}/source/{$pages[1]['slug']}/link/{$links[$about]}")
        ->assertOk()
        ->assertJsonPath('data.index.title', 'Hello');
    $this->getJson("/api/sections/{$section['slug']}")->assertOk()->assertJsonPath('data.pagesCount', 3);
    $this->getJson('/api/sections')->assertOk();
});

it('answers as described for the content models', function () {
    $body = ['name' => 'events', 'title' => 'Events', 'intent' => 'editorial-content', 'accessScope' => 'internal', 'hasPermalink' => true];
    crudOf('content-models', $body, ['title' => 'Agenda', 'intent' => 'editorial-content', 'accessScope' => 'internal']);

    $model = $this->postJson('/api/content-models', $body)->json('data.id');
    $item = ['contentModelId' => $model, 'title' => 'Concert', 'isActive' => true, 'createdByType' => 'admin', 'contentModelData' => ['index' => ['city' => 'Lome']]];
    crudOf('content-model/items', $item, ['title' => 'Festival']);

    $ids = array_map(fn () => $this->postJson('/api/content-model/items', $item)->json('data.id'), [1, 2]);
    $this->putJson("/api/content-model-items/related/$ids[0]", ['relatedItems' => [$ids[1]]])->assertOk();
    $this->postJson('/api/content-model-items/list', ['ids' => $ids])->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/content-model-items/search/concert/$model")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/content-models')->assertOk();
});

it('answers as described for the permalinks', function () {
    $body = ['pathPrefix' => '/news', 'contentType' => 'news-article', 'contentParam' => 'slug'];
    crudOf('permalinks', $body, ['contentParam' => 'id']);

    $this->putJson('/api/permalinks', [[...$body, 'contentId' => null, 'pageId' => null]])->assertOk();
});

it('answers as described for the ads', function () {
    $space = ['id' => 'banner', 'contentType' => 'image', 'reusable' => true];
    crudOf('ad-identifiers', $space, ['contentSize' => '300x250']);

    $this->postJson('/api/ad-identifiers', $space)->assertCreated();
    crudOf('ads', ['pid' => 'banner', 'title' => 'Sales', 'content' => 'ads/sales.png', 'display' => true], ['title' => 'Winter sales']);
});

it('answers as described for the news', function () {
    crudOf('news-categories', ['name' => 'Sport', 'isActive' => true], ['name' => 'Sports'], hasTrash: true);
    crudOf('news-tags', ['name' => 'Cup', 'isActive' => true], ['name' => 'Cups'], hasTrash: true);

    $category = $this->postJson('/api/news-categories', ['name' => 'Sport', 'isActive' => true])->json('data.id');
    $tag = $this->postJson('/api/news-tags', ['name' => 'Cup', 'isActive' => true])->json('data.id');
    $article = ['title' => 'Final', 'content' => 'Text', 'featuredImage' => 'a.jpg', 'status' => 3, 'allowComments' => true, 'isHeadline' => true, 'categories' => [$category], 'tags' => [$tag]];
    crudOf('news-articles', $article, ['title' => 'The final'], hasTrash: true);
    $this->postJson('/api/news-articles', $article)->assertCreated();

    $this->getJson('/api/news-articles/random/5')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/news-articles/list/months')->assertOk()->assertJsonCount(1, 'data');
    $this->putJson('/api/news-categories/position', ['items' => [['id' => $category]]])->assertOk();

    // These addresses used to be taken for the one of a single content
    $this->getJson('/api/news-articles/categories')->assertOk()->assertJsonPath('data.0.categories.0.name', 'Sport');
    $this->getJson('/api/news-categories/articles')->assertOk()->assertJsonPath('data.0.articles.0.title', 'Final');
    $this->getJson("/api/news-categories/articles/$category")->assertOk();
    $this->getJson('/api/news-tags/articles')->assertOk()->assertJsonPath('data.0.articles.0.title', 'Final');
    $this->getJson("/api/news-tags/articles/$tag")->assertOk();

    $comment = ['content' => 'Well done', 'articleId' => NewsArticle::value('id')];
    crudOf('news-comments', $comment, ['content' => 'Bravo'], hasTrash: true);
});

it('answers as described for the videos', function () {
    crudOf('video-categories', ['name' => 'Live', 'isActive' => true], ['name' => 'Lives'], hasTrash: true);

    $category = $this->postJson('/api/video-categories', ['name' => 'Live', 'isActive' => true])->json('data.id');
    $video = ['title' => 'Concert', 'path' => 'videos/a.mp4', 'source' => 'self-hosted', 'displayType' => 'horizontal', 'isVisible' => true, 'categories' => [$category]];
    crudOf('video-items', $video, ['title' => 'Festival'], hasTrash: true);
    $this->postJson('/api/video-items', $video)->assertCreated();

    $this->getJson('/api/video-categories/items')->assertOk()->assertJsonPath('data.0.items.0.title', 'Concert');
    $this->getJson("/api/video-categories/items/$category")->assertOk();
    $this->putJson('/api/video-categories/position', ['items' => [['id' => $category]]])->assertOk();
    $this->putJson('/api/video-settings', ['youtubeApiKey' => ''])->assertOk();
    $this->getJson('/api/video-settings')->assertOk()->assertJsonCount(1, 'data');
    $this->putJson('/api/video-items/youtube/channel-videos')->assertNotFound();
});

it('answers as described for the media library', function () {
    $file = MediaFile::create(['name' => 'photo.jpg', 'path' => 'media/photo.jpg', 'size' => 10, 'type' => 2, 'sender_id' => $this->user->id]);

    $this->postJson('/api/media-files/list', ['ids' => [$file->id]])->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/media-files/paths/list', ['paths' => [$file->path]])->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/media-files/search/photo')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/count/media-files/type/{$file->type}")->assertOk()->assertJsonPath('data', 1);
    $this->deleteJson("/api/media-files/{$file->id}")->assertOk();
    $this->getJson('/api/count/media-files/trashed')->assertOk()->assertJsonPath('data', 1);
    $this->putJson("/api/media-files/restore/{$file->id}")->assertOk();
    $this->getJson("/api/media-files/{$file->id}")->assertOk();
});

it('answers as described for the newsletter', function () {
    $campaign = ['title' => 'January', 'subject' => 'News', 'content' => '<p>Hi</p>', 'rawContent' => '{}', 'recipients' => ['a@example.com']];
    crudOf('newsletter/campaigns', $campaign, ['title' => 'February'] + $campaign);

    // It used to be saved with the list a second time, in `*`
    $id = $this->postJson('/api/newsletter/campaigns', $campaign)->assertJsonPath('data.recipients', ['a@example.com'])->json('data.id');
    DB::table('newsletter_campaigns')->update(['recipients' => '{"0":"a@example.com","*":["a@example.com"]}']);
    $this->getJson("/api/newsletter/campaigns/$id")->assertJsonPath('data.recipients', ['a@example.com']);

    foreach (['emails' => ['email' => 'a@example.com'], 'phones' => ['phone' => '+22890112233']] as $path => $body) {
        $key = array_key_first($body);
        $this->postJson("/api/newsletter/$path", $body)->assertCreated();
        $id = $this->getJson("/api/newsletter/$path")->assertOk()->json('data.0.id');
        $this->getJson("/api/newsletter/$path/$id")->assertOk();
        $this->putJson("/api/newsletter/$path/$id", [$key => $key === 'email' ? 'b@example.com' : '+22890445566'])->assertOk();
        $this->deleteJson("/api/newsletter/$path/$id")->assertOk();
    }
});

it('answers as described for the accounts', function () {
    $this->getJson('/api/user/phone/+22890112233')->assertOk()->assertJsonPath('data.id', $this->user->id);
    $this->getJson('/api/user/username/root')->assertOk()->assertJsonPath('data.id', $this->user->id);
    $this->getJson('/api/users/type/administrators')->assertOk();
    $this->getJson('/api/permissions/'.Permission::value('id'))->assertOk();

    foreach (['administrators', 'others', 'news-articles/status/3', "news-articles/author/{$this->user->id}", 'news-categories', 'news-comments', 'news-tags'] as $count) {
        expect($this->getJson("/api/count/$count")->assertOk()->json('data'))->toBeInt();
    }

    $this->postJson('/api/auth/edit-username', ['username' => 'boss'])->assertOk();
    expect($this->user->fresh()->username)->toBe('boss');
});

it('gives the devices, the sessions and the place of an account', function () {
    $this->getJson('/api/user/place')->assertOk()->assertJsonMissingPath('data');
    $this->postJson('/api/user-place', ['userId' => $this->user->id, 'country' => 'Togo'])->assertCreated();
    UserDevice::create(['user_id' => $this->user->id, 'device_id' => 'phone-1', 'is_active' => true]);
    UserSession::create(['user_id' => $this->user->id, 'ip_address' => '127.0.0.1', 'last_activity' => now()]);
    Sanctum::actingAs($this->user->fresh(), ['*']);

    foreach (['', "/{$this->user->id}"] as $suffix) {
        $this->getJson("/api/user/devices$suffix")->assertOk()->assertJsonPath('data.0.deviceId', 'phone-1');
        $this->getJson("/api/user/sessions$suffix")->assertOk()->assertJsonPath('data.0.ipAddress', '127.0.0.1');
        $this->getJson("/api/user/place$suffix")->assertOk()->assertJsonPath('data.country', 'Togo');
    }

    expect(UserPlace::count())->toBe(1);
});

it('answers as described for the tokens and the sign-ins', function () {
    $this->getJson('/api/auth/tokens/create/app')->assertOk();
    $id = $this->getJson('/api/auth/tokens/app')->assertOk()->json('data.0.id');
    $this->postJson("/api/auth/tokens/revoke/$id")->assertOk();
    $this->postJson("/api/auth/tokens/revoke/$id")->assertNotFound();

    $token = $this->user->createToken('Pixel 8')->accessToken->id;
    $session = Str::random(40);
    DB::table('sessions')->insert(['id' => $session, 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);

    expect(collect($this->getJson('/api/sessions')->assertOk()->json('data'))->pluck('type')->unique()->sort()->values()->all())->toBe(['mobile', 'web']);
    $this->deleteJson("/api/sessions/mobile/$token")->assertOk();
    $this->deleteJson("/api/sessions/web/$session")->assertOk();
    $this->deleteJson('/api/sessions/other/1')->assertStatus(400);
    $this->deleteJson('/api/sessions/revoke-all')->assertOk();
});

it('answers as described for the notifications', function () {
    $this->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['title' => 'Hello']]);

    foreach (['', '/unread', '?pageSize=5'] as $suffix) {
        $this->getJson("/api/notifications$suffix")->assertOk();
    }

    $this->putJson('/api/notifications/mark-all')->assertOk();
    $this->getJson('/api/notifications/read')->assertOk()->assertJsonCount(1, 'data');
});

it('answers as described for the tools', function () {
    $this->postJson('/api/data-changes', ['tableName' => 'custom', 'changeId' => 'a'])->assertForbidden();
    $this->deleteJson('/api/data-changes/'.DataChange::value('id'))->assertOk();

    $this->putJson('/api/backups/settings', ['frequency' => 'weekly', 'keep' => 5, 'media' => true])->assertOk();
    $this->postJson('/api/email', ['subject' => 'Hi', 'title' => 'Hi', 'content' => 'Text', 'recipients' => ['a@example.com']])->assertOk();
    Mail::assertSent(CommonMail::class);

    $this->postJson('/api/sms', [])->assertStatus(422);
    $this->postJson('/api/mail-settings/test', [])->assertStatus(422);
    $this->postJson('/api/auth/google', [])->assertForbidden();
    $this->postJson('/api/auth/apple', [])->assertForbidden();
});
