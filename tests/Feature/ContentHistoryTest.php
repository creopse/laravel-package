<?php

use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\ContentVersion;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

function texts(string $en, ?string $fr = null): string
{
    return json_encode(array_filter(['en' => $en, 'fr' => $fr]));
}

function editor(string $firstname = 'Ada'): User
{
    $user = User::factory()->create(['firstname' => $firstname, 'lastname' => 'Doe']);
    $user->givePermissionTo(PermissionList::MANAGE_CONTENT->value, PermissionList::MANAGE_NEWS->value);
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function article(array $attributes = []): NewsArticle
{
    return NewsArticle::create([
        'title' => texts('Old title', 'Ancien titre'),
        'content' => texts('<p>Old text</p>'),
        'status' => 3,
        ...$attributes,
    ]);
}

/** @return array{Page, Section, string} the page, its section and the key of the section */
function pageWithSection(array $data = ['index' => ['heading' => 'Old']]): array
{
    $page = Page::create(['name' => 'home', 'title' => texts('Home')]);
    $section = Section::create([
        'name' => 'hero',
        'title' => texts('Banner'),
        'data_structure' => [
            'index' => [['key' => 'heading', 'label' => texts('Heading'), 'type' => 'text']],
            'team_members' => ['key' => 'team_members', 'title' => texts('Team'), 'items' => [
                ['key' => 'full_name', 'label' => texts('Name'), 'type' => 'text'],
            ]],
        ],
    ]);

    PageSection::create([
        'page_id' => $page->id, 'section_id' => $section->id, 'link_id' => 'default',
        'data_source_page_id' => $page->id, 'data_source_link_id' => 'default', 'data' => $data, 'settings' => [],
    ]);

    return [$page, $section, "{$page->id}:{$section->id}:default"];
}

function saveSection($test, Section $section, Page $page, array $data, array $more = [])
{
    return $test->putJson("/api/sections/{$section->slug}", [
        'data_source_page_id' => $page->id, 'data_source_link_id' => 'default', 'data' => $data, ...$more,
    ]);
}

beforeEach(fn () => editor());

it('keeps what an article was before its first change, then each change with its author', function () {
    $article = article();

    $this->putJson("/api/news-articles/{$article->id}", ['title' => texts('New title', 'Ancien titre')])->assertOk();

    $versions = $this->getJson("/api/content-versions/article/{$article->id}")->assertOk()->json('data');

    expect($versions)->toHaveCount(2)
        ->and($versions[0])->toMatchArray(['user' => 'Ada Doe', 'isCurrent' => true, 'restoredFrom' => null])
        ->and($versions[0]['changes'])->toEqual([['field' => 'title', 'labels' => []]])
        ->and($versions[1])->toMatchArray(['user' => null, 'isCurrent' => false, 'changes' => []]);
});

it('starts the history of a new article and of a new item with their author', function () {
    $this->postJson('/api/news-articles', [
        'title' => texts('Hello'), 'content' => texts('Text'), 'featured_image' => 'a.jpg', 'status' => 1,
        'allow_comments' => true, 'is_headline' => false,
    ])->assertSuccessful();
    $model = ContentModel::create(['name' => 'member', 'title' => 'Member']);
    $this->postJson('/api/content-model/items', ['content_model_id' => $model->id, 'title' => 'Bob', 'content_model_data' => ['index' => ['a' => 1]], 'is_active' => true, 'created_by_type' => ItemCreatorType::ADMIN->value])->assertSuccessful();

    expect(ContentVersion::with('user')->get()->map(fn ($version) => [$version->type, $version->user?->firstname])->all())
        ->toBe([['article', 'Ada'], ['item', 'Ada']]);
});

it('adds no version when nothing changed, or only the status', function () {
    $article = article();
    $url = "/api/news-articles/{$article->id}";

    $this->putJson($url, ['title' => $article->title])->assertOk();
    $this->putJson($url, ['status' => 1])->assertOk();

    expect(ContentVersion::count())->toBe(1);
});

it('shows what putting a version back would change', function () {
    $article = article();
    $this->putJson("/api/news-articles/{$article->id}", [
        'title' => texts('New title', 'Ancien titre'), 'content' => texts('<p>New &amp; better</p><p>text</p>'),
    ])->assertOk();

    $first = ContentVersion::oldest('id')->first();
    $changes = $this->getJson("/api/content-versions/article/{$article->id}/{$first->id}")->assertOk()->json('data');

    expect($changes)->toEqual([
        ['field' => 'title', 'labels' => [], 'lang' => 'en', 'before' => 'New title', 'after' => 'Old title', 'sameText' => false],
        ['field' => 'content', 'labels' => [], 'lang' => 'en', 'before' => "New & better\ntext", 'after' => 'Old text', 'sameText' => false],
    ]);
});

it('puts an article back with its categories, without touching its address or status', function () {
    $category = NewsCategory::create(['name' => texts('Local')]);
    $article = article();
    $article->categories()->sync([$category->id]);
    $slug = $article->fresh()->slug;

    $this->putJson("/api/news-articles/{$article->id}", ['title' => texts('New title'), 'categories' => [], 'status' => 1])->assertOk();
    $address = $article->fresh()->slug;
    $first = ContentVersion::oldest('id')->first();

    $this->postJson("/api/content-versions/article/{$article->id}/{$first->id}/restore")->assertOk();

    $article->refresh();
    expect($article->title)->toBe(texts('Old title', 'Ancien titre'))
        ->and($article->categories->modelKeys())->toBe([$category->id])
        ->and($article->slug)->toBe($address)
        ->and($article->getRawOriginal('status'))->toEqual(1);

    // It can be undone: the version put back is a new one
    $versions = $this->getJson("/api/content-versions/article/{$article->id}")->json('data');
    expect($versions)->toHaveCount(3)
        ->and($versions[0]['restoredFrom'])->not->toBeNull()
        ->and($versions[0]['isCurrent'])->toBeTrue();
});

it('names the fields of a section as its form does', function () {
    [$page, $section, $key] = pageWithSection();

    saveSection($this, $section, $page, ['index' => ['heading' => 'New'], 'teamMembers' => [['fullName' => 'Bob']]])->assertOk();

    $first = ContentVersion::where('type', 'section')->oldest('id')->first();
    $changes = $this->getJson("/api/content-versions/section/{$key}/{$first->id}")->assertOk()->json('data');

    expect(collect($changes)->map(fn ($change) => [$change['labels'], $change['before'], $change['after']])->all())->toEqual([
        [[texts('Heading')], 'New', 'Old'],
        [[texts('Team'), '#1', texts('Name')], 'Bob', null],
    ]);

    $this->postJson("/api/content-versions/section/{$key}/{$first->id}/restore")->assertOk();
    expect(PageSection::sole()->data)->toEqual(['index' => ['heading' => 'Old']]);
});

it('brings back a removed section with its content, and the order of the page', function () {
    [$page, $section] = pageWithSection();
    $page->update(['sections_order' => ['hero__default']]);

    $this->putJson("/api/pages/{$page->slug}", [
        'sections_order' => [], 'removed_sections_ids' => [['id' => $section->id, 'link_id' => 'default']],
    ])->assertOk();
    expect(PageSection::count())->toBe(0);

    $version = ContentVersion::where('type', 'page')->oldest('id')->first();
    $changes = $this->getJson("/api/content-versions/page/{$page->id}/{$version->id}")->json('data');
    expect(collect($changes)->firstWhere('field', 'sections')['after'])->toBe([texts('Banner')]);

    $this->postJson("/api/content-versions/page/{$page->id}/{$version->id}/restore")->assertOk();

    expect(PageSection::sole()->data)->toEqual(['index' => ['heading' => 'Old']])
        ->and(array_values((array) $page->fresh()->sections_order))->toBe(['hero__default']);
});

it('puts an item back with its links', function () {
    $model = ContentModel::create(['name' => 'member', 'title' => 'Member', 'data_structure' => []]);
    [$item, $other] = [
        ContentModelItem::create(['content_model_id' => $model->id, 'title' => 'Bob', 'content_model_data' => ['index' => ['city' => 'Lomé']]]),
        ContentModelItem::create(['content_model_id' => $model->id, 'title' => 'Eve']),
    ];
    $item->relatedItems()->attach($other->id);

    $this->putJson("/api/content-model/items/{$item->id}", ['title' => 'Robert', 'content_model_data' => ['index' => ['city' => 'Paris']]])->assertOk();
    $item->relatedItems()->detach();

    $first = ContentVersion::oldest('id')->first();
    $this->postJson("/api/content-versions/item/{$item->id}/{$first->id}/restore")->assertOk();

    $item = ContentModelItem::find($item->id);
    expect($item->title)->toBe('Bob')
        ->and($item->content_model_data)->toEqual(['index' => ['city' => 'Lomé']])
        ->and($item->relatedItems->modelKeys())->toBe([$other->id]);
});

it('keeps the last versions only, or none', function (int $limit, int $kept) {
    config(['creopse.content_versions' => $limit]);
    $article = article();

    foreach (range(1, 5) as $i) {
        $this->putJson("/api/news-articles/{$article->id}", ['title' => texts("Title {$i}")])->assertOk();
    }

    expect(ContentVersion::count())->toBe($kept);
})->with([[3, 3], [0, 0]]);

it('forgets a content that was deleted for good', function () {
    [$page, $section] = pageWithSection();
    saveSection($this, $section, $page, ['index' => ['heading' => 'New']])->assertOk();
    $this->putJson("/api/pages/{$page->slug}", ['sections_disabled' => ['hero__default']])->assertOk();
    expect(ContentVersion::count())->toBeGreaterThan(2);

    $this->deleteJson("/api/pages/{$page->slug}")->assertOk();

    expect(ContentVersion::count())->toBe(0);
});

it('refuses to erase what someone else saved meanwhile', function () {
    $article = article();
    $opened = $article->fresh()->updated_at->toJSON();
    $url = "/api/news-articles/{$article->id}";

    $this->travel(1)->minutes();
    editor('Grace');
    $this->putJson($url, ['title' => texts('By Grace'), 'base_updated_at' => $opened])->assertOk();

    editor('Ada');
    $this->putJson($url, ['title' => texts('By Ada'), 'base_updated_at' => $opened])
        ->assertStatus(409)
        ->assertJsonPath('errorCode', 'content/changed')
        ->assertJsonPath('data.user', 'Grace Doe');
    expect($article->fresh()->title)->toBe(texts('By Grace'));

    // Confirmed: sent again without the date
    $this->putJson($url, ['title' => texts('By Ada')])->assertOk();
    expect($article->fresh()->title)->toBe(texts('By Ada'));
});

it('protects the sections, the pages and the items as well', function () {
    [$page, $section] = pageWithSection();
    $model = ContentModel::create(['name' => 'member', 'title' => 'Member']);
    $item = ContentModelItem::create(['content_model_id' => $model->id, 'title' => 'Bob']);
    $old = ['base_updated_at' => now()->subHour()->toJSON()];

    saveSection($this, $section, $page, ['index' => ['heading' => 'New']], $old)->assertStatus(409);
    $this->putJson("/api/pages/{$page->slug}", ['sections_order' => [], ...$old])->assertStatus(409);
    $this->putJson("/api/content-model/items/{$item->id}", ['title' => 'Rob', ...$old])->assertStatus(409);

    expect(PageSection::sole()->data)->toEqual(['index' => ['heading' => 'Old']]);
});

it('gives the date to start the next change of a section from', function () {
    [$page, $section] = pageWithSection();

    $this->travel(1)->minutes();
    $date = saveSection($this, $section, $page, ['index' => ['heading' => 'A']])->assertOk()->json('data.contentUpdatedAt');
    $this->travel(1)->minutes();

    saveSection($this, $section, $page, ['index' => ['heading' => 'B']], ['base_updated_at' => $date])->assertOk();

    $pivot = $this->getJson("/api/sections/{$section->slug}/link/default/page/{$page->id}")->json('data.pages.0.pivot');
    expect($pivot['updated_at'] ?? $pivot['updatedAt'])->toBe(PageSection::sole()->updated_at->toJSON());
});

it('does not take a new position for a change', function () {
    $model = ContentModel::create(['name' => 'member', 'title' => 'Member']);
    $item = ContentModelItem::create(['content_model_id' => $model->id, 'title' => 'Bob']);
    $date = $item->fresh()->updated_at;

    $this->travel(1)->minutes();
    $this->putJson('/api/content-model-items/position', ['items' => [['id' => 0], ['id' => $item->id]]])->assertOk();

    expect($item->fresh()->position)->toBe(1)
        ->and($item->fresh()->updated_at->equalTo($date))->toBeTrue();
});

it('asks for the permission of each type of content', function () {
    $article = article();
    $page = Page::create(['name' => 'home', 'title' => texts('Home')]);

    $user = User::factory()->create();
    $user->givePermissionTo(PermissionList::MANAGE_NEWS->value);
    Sanctum::actingAs($user, ['*']);

    $this->getJson("/api/content-versions/article/{$article->id}")->assertOk();
    $this->getJson("/api/content-versions/page/{$page->id}")->assertStatus(403);
    $this->getJson('/api/content-versions/user/1')->assertStatus(404);
    $this->getJson('/api/content-versions/article/999999')->assertStatus(404);
});

it('does not give the versions to a guest', function () {
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/content-versions/article/1')->assertStatus(401);
});
