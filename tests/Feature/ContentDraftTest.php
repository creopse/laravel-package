<?php

use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

function draftEditor(string $firstname = 'Ada', ?PermissionList $only = null): User
{
    $user = User::factory()->create(['firstname' => $firstname, 'lastname' => 'Doe']);
    $user->givePermissionTo($only ? [$only->value] : [PermissionList::MANAGE_CONTENT->value, PermissionList::MANAGE_NEWS->value]);
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function draftedArticle(): NewsArticle
{
    return NewsArticle::create(['title' => '{"en":"Live"}', 'content' => '{"en":"Text"}', 'status' => 3]);
}

/** @return array{Page, Section, string} */
function draftedPage(): array
{
    $page = Page::create(['name' => 'home', 'title' => '{"en":"Home"}']);
    $section = Section::create(['name' => 'hero', 'title' => '{"en":"Banner"}']);
    PageSection::create([
        'page_id' => $page->id, 'section_id' => $section->id, 'link_id' => 'default',
        'data_source_page_id' => $page->id, 'data_source_link_id' => 'default', 'data' => ['index' => ['heading' => 'Live']], 'settings' => [],
    ]);

    return [$page, $section, "{$page->id}:{$section->id}:default"];
}

function saveDraft($test, string $type, int|string $key, array $state = ['title' => 'Draft'], array $more = [], array $options = [])
{
    return $test->putJson('/api/content-drafts', [
        'drafts' => [['type' => $type, 'key' => (string) $key, 'state' => json_encode($state), ...$more]], ...$options,
    ]);
}

function revision(): int
{
    return ContentDraft::max('revision');
}

beforeEach(fn () => draftEditor());

it('keeps a draft without touching the content, and gives it back as it was sent', function () {
    $article = draftedArticle();
    $state = ['snake_key' => ['camelKey' => 'Draft', 'Other Key' => [1, null]]];

    saveDraft($this, 'article', $article->id, $state, ['base_updated_at' => $article->updated_at->toJSON()])
        ->assertOk()->assertJsonPath('data.0.user', 'Ada Doe');

    $draft = $this->getJson("/api/content-drafts/article/{$article->id}")->assertOk()->json('data');

    expect(json_decode($draft['state'], true))->toBe($state)
        ->and($draft['baseUpdatedAt'])->toBe($article->updated_at->toJSON())
        ->and($article->fresh()->title)->toBe($article->title)
        ->and($article->fresh()->updated_at->equalTo($article->updated_at))->toBeTrue();
});

it('answers nothing for a content without a draft', function () {
    $this->getJson('/api/content-drafts/article/'.draftedArticle()->id)->assertOk()->assertJsonPath('data', null);
});

it('lists the contents with a draft, the sections along with the pages', function () {
    [$page, , $key] = draftedPage();
    $article = draftedArticle();
    saveDraft($this, 'page', $page->id)->assertOk();
    saveDraft($this, 'section', $key)->assertOk();
    saveDraft($this, 'article', $article->id)->assertOk();

    $pages = $this->getJson('/api/content-drafts/page')->assertOk()->json('data');

    expect(collect($pages)->pluck('key', 'type')->all())->toEqual(['page' => (string) $page->id, 'section' => $key])
        ->and($pages[0])->not->toHaveKey('state');
    $this->getJson('/api/content-drafts/article')->assertOk()->assertJsonCount(1, 'data');
});

it('has one draft per content, that another editor can continue', function () {
    $id = draftedArticle()->id;
    saveDraft($this, 'article', $id)->assertOk();
    draftEditor('Grace');

    saveDraft($this, 'article', $id, ['title' => 'Grace'], ['revision' => revision()])
        ->assertOk()->assertJsonPath('data.0.user', 'Grace Doe');

    expect(ContentDraft::count())->toBe(1);
});

it('does not overwrite the draft of someone else unless told to', function () {
    [$page, , $key] = draftedPage();
    saveDraft($this, 'section', $key, ['title' => 'Ada'])->assertOk();
    draftEditor('Grace');
    $drafts = [
        ['type' => 'page', 'key' => (string) $page->id, 'state' => '{}'],
        ['type' => 'section', 'key' => $key, 'state' => '{"title":"Grace"}'],
    ];

    $this->putJson('/api/content-drafts', ['drafts' => $drafts])
        ->assertStatus(409)->assertJsonPath('errorCode', 'content/draft_changed')->assertJsonPath('data.user', 'Ada Doe');
    // All or none
    expect(ContentDraft::pluck('state')->all())->toBe(['{"title":"Ada"}']);

    $this->putJson('/api/content-drafts', ['drafts' => $drafts, 'overwrite' => true])->assertOk();
    expect(ContentDraft::where('type', 'section')->value('state'))->toBe('{"title":"Grace"}');
});

it('does not take a draft started again for the previous one', function () {
    $id = draftedArticle()->id;
    saveDraft($this, 'article', $id)->assertOk();
    $opened = revision();
    $this->deleteJson("/api/content-drafts/article/{$id}")->assertOk();
    $this->travel(5)->seconds();
    draftEditor('Grace');
    saveDraft($this, 'article', $id)->assertOk();

    draftEditor('Bob');
    saveDraft($this, 'article', $id, ['title' => 'Bob'], ['revision' => $opened])->assertStatus(409);
});

it('forgets the draft of an article once published', function () {
    $article = draftedArticle();
    saveDraft($this, 'article', $article->id)->assertOk();

    // Changing the status from the list is not publishing the draft
    $this->putJson("/api/news-articles/{$article->id}", ['status' => 1])->assertOk();
    expect(ContentDraft::count())->toBe(1);

    $this->putJson("/api/news-articles/{$article->id}", ['title' => '{"en":"New"}', 'draft_revision' => revision()])->assertOk();
    expect(ContentDraft::count())->toBe(0)->and($article->fresh()->title)->toBe('{"en":"New"}');
});

it('forgets the drafts of an item, of a section and of a page once published', function () {
    [$page, $section, $key] = draftedPage();
    $model = ContentModel::create(['name' => 'member', 'title' => 'Member']);
    $item = ContentModelItem::create(['content_model_id' => $model->id, 'title' => 'Bob', 'content_model_data' => [], 'is_active' => true, 'created_by_type' => ItemCreatorType::ADMIN->value]);
    foreach (['item' => $item->id, 'section' => $key, 'page' => $page->id] as $type => $id) {
        saveDraft($this, $type, $id)->assertOk();
    }

    $this->putJson("/api/content-model/items/{$item->id}", ['title' => 'Al', 'draft_revision' => revision()])->assertOk();
    $this->putJson("/api/sections/{$section->slug}", [
        'data_source_page_id' => $page->id, 'data_source_link_id' => 'default', 'data' => ['index' => ['heading' => 'New']], 'draft_revision' => revision(),
    ])->assertOk();
    $this->putJson("/api/pages/{$page->slug}", ['sections_disabled' => [], 'draft_revision' => revision()])->assertOk();

    expect(ContentDraft::count())->toBe(0);
});

it('keeps a draft saved by someone else while the previous one was being published', function () {
    $article = draftedArticle();
    saveDraft($this, 'article', $article->id)->assertOk();
    $published = revision();
    saveDraft($this, 'article', $article->id, ['title' => 'Newer'], ['revision' => revision()])->assertOk();

    $this->putJson("/api/news-articles/{$article->id}", ['title' => '{"en":"New"}', 'draft_revision' => $published])->assertOk();

    expect(ContentDraft::value('state'))->toBe('{"title":"Newer"}');
});

it('keeps the draft when its publication is refused', function () {
    $article = draftedArticle();
    saveDraft($this, 'article', $article->id)->assertOk();

    $this->putJson("/api/news-articles/{$article->id}", ['title' => '{"en":"New"}', 'draft_revision' => revision(), 'base_updated_at' => '2020-01-01T00:00:00Z'])->assertStatus(409);

    expect(ContentDraft::count())->toBe(1);
});

it('deletes a draft on request, and with its content', function () {
    [$page, $section, $key] = draftedPage();
    $article = draftedArticle();
    saveDraft($this, 'article', $article->id)->assertOk();
    $this->deleteJson("/api/content-drafts/article/{$article->id}")->assertOk();
    expect(ContentDraft::count())->toBe(0);

    saveDraft($this, 'section', $key)->assertOk();
    $this->putJson("/api/pages/{$page->slug}", ['removed_sections_ids' => [['id' => $section->id, 'link_id' => 'default']]])->assertOk();
    expect(ContentDraft::count())->toBe(0);

    saveDraft($this, 'page', $page->id)->assertOk();
    $this->deleteJson("/api/pages/{$page->slug}")->assertOk();
    expect(ContentDraft::count())->toBe(0);
});

it('is reserved to those who can edit the content', function () {
    $article = draftedArticle();
    [$page] = draftedPage();
    saveDraft($this, 'article', $article->id)->assertOk();

    draftEditor('Bob', PermissionList::MANAGE_CONTENT);
    saveDraft($this, 'page', $page->id)->assertOk();
    saveDraft($this, 'article', $article->id)->assertForbidden();
    $this->getJson('/api/content-drafts/article')->assertForbidden();
    $this->getJson("/api/content-drafts/article/{$article->id}")->assertForbidden();
    $this->deleteJson("/api/content-drafts/article/{$article->id}")->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/content-drafts/page')->assertUnauthorized();
});

it('refuses a draft for a content that does not exist, or of an unknown type', function () {
    saveDraft($this, 'article', 999)->assertNotFound();
    saveDraft($this, 'menu', 1)->assertStatus(422);
});
