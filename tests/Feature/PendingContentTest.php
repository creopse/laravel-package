<?php

use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

function pendingContentFor(PermissionList ...$permissions): array
{
    $user = User::factory()->create(['firstname' => 'Ada', 'lastname' => 'Doe']);
    $user->givePermissionTo([PermissionList::VIEW_DASHBOARD->value, ...array_map(fn ($permission) => $permission->value, $permissions)]);
    Sanctum::actingAs($user, ['*']);

    return test()->getJson('/api/pending-content')->assertOk()->json('data');
}

function pendingDraft(string $type, int|string $key, int $minutesAgo = 0): void
{
    $draft = ContentDraft::create(['type' => $type, 'key' => (string) $key, 'state' => '{}', 'revision' => 1]);
    $draft->forceFill(['updated_at' => now()->subMinutes($minutesAgo)])->saveQuietly();
}

it('lists the articles to review', function () {
    foreach ([1, 2, 3] as $status) {
        NewsArticle::create(['title' => "{\"en\":\"Status {$status}\"}", 'content' => '{"en":"Text"}', 'status' => $status]);
    }

    $articles = pendingContentFor(PermissionList::MANAGE_NEWS)['articles'];

    expect($articles['total'])->toBe(1)
        ->and(array_column($articles['items'], 'title'))->toBe(['{"en":"Status 2"}']);
});

it('lists the contents with unpublished changes, a page and its sections once', function () {
    $article = NewsArticle::create(['title' => '{"en":"News"}', 'content' => '{"en":"Text"}', 'status' => 3]);
    $page = Page::create(['name' => 'home', 'title' => '{"en":"Home"}']);
    $model = ContentModel::create(['name' => 'services', 'title' => '{"en":"Services"}', 'title_field_name' => 'label']);
    $item = ContentModelItem::create([
        'content_model_id' => $model->id, 'title' => 'One', 'content_model_data' => ['index' => ['label' => 'Repairs']],
        'created_by_type' => ItemCreatorType::ADMIN,
    ]);

    pendingDraft('article', $article->id, 3);
    pendingDraft('item', $item->id, 2);
    pendingDraft('page', $page->id, 5);
    pendingDraft('section', "{$page->id}:1:default", 1);
    pendingDraft('section', "{$page->id}:2:default", 4);
    pendingDraft('article', 999);

    $drafts = pendingContentFor(PermissionList::MANAGE_NEWS, PermissionList::MANAGE_CONTENT)['drafts'];

    expect($drafts['total'])->toBe(3)
        ->and(array_column($drafts['items'], 'type'))->toBe(['page', 'item', 'article'])
        ->and($drafts['items'][0])->toMatchArray(['title' => '{"en":"Home"}', 'slug' => $page->slug])
        ->and($drafts['items'][1]['contentModel'])->toMatchArray(['id' => $model->id, 'titleFieldName' => 'label'])
        ->and($drafts['items'][1]['contentModelData']['index']['label'])->toBe('Repairs');
});

it('lists the comments of the week, without the hidden ones', function () {
    AppSetting::updateOrCreate(['key' => AppSetting::APPROVE_COMMENTS], ['value' => '0']);
    $article = NewsArticle::create(['title' => '{"en":"News"}', 'content' => '{"en":"Text"}', 'status' => 3]);

    foreach ([['new', 1, true], ['old', 8, true], ['hidden', 1, false]] as [$content, $days, $active]) {
        NewsComment::create(['name' => 'Bob', 'email' => 'bob@site.test', 'content' => $content, 'article_id' => $article->id, 'is_active' => $active])
            ->forceFill(['created_at' => now()->subDays($days), 'reviewed_at' => $active ? null : now()])->saveQuietly();
    }

    $comments = pendingContentFor(PermissionList::MANAGE_NEWS)['comments'];

    expect($comments['total'])->toBe(1)
        ->and($comments['items'][0])->toMatchArray(['content' => 'new', 'user' => 'Bob', 'article' => '{"en":"News"}'])
        ->and($comments['items'][0])->not->toHaveKey('email');
});

it('counts them all but lists five', function () {
    foreach (range(1, 7) as $number) {
        NewsArticle::create(['title' => "{\"en\":\"{$number}\"}", 'content' => '{"en":"Text"}', 'status' => 2]);
    }

    expect(pendingContentFor(PermissionList::MANAGE_NEWS)['articles'])->total->toBe(7)->items->toHaveCount(5);
});

it('starts with the article that waits the most, with its image', function () {
    foreach (['Recent' => 1, 'Old' => 9] as $title => $days) {
        NewsArticle::create([
            'title' => "{\"en\":\"{$title}\"}", 'content' => '{"en":"Text"}', 'status' => 2,
            'featured_image' => $title === 'Old' ? 'uploads/a.jpg' : null,
        ])->forceFill(['updated_at' => now()->subDays($days)])->saveQuietly();
    }

    $items = pendingContentFor(PermissionList::MANAGE_NEWS)['articles']['items'];

    expect(array_column($items, 'title'))->toBe(['{"en":"Old"}', '{"en":"Recent"}'])
        ->and($items[0]['image'])->toEndWith('/storage/uploads/a.jpg')
        ->and($items[1]['image'])->toBeNull();
});

it('gives each user what they manage', function () {
    $article = NewsArticle::create(['title' => '{"en":"News"}', 'content' => '{"en":"Text"}', 'status' => 3]);
    $page = Page::create(['name' => 'home', 'title' => '{"en":"Home"}']);
    pendingDraft('article', $article->id);
    pendingDraft('page', $page->id);

    $types = fn (array $pending) => array_column($pending['drafts']['items'], 'type');

    expect($types(pendingContentFor(PermissionList::MANAGE_NEWS)))->toBe(['article']);

    $content = pendingContentFor(PermissionList::MANAGE_CONTENT);
    expect($types($content))->toBe(['page'])
        ->and($content['articles'])->toBeNull()
        ->and($content['comments'])->toBeNull();

    expect(pendingContentFor())->each->toBeNull();
});

it('is only for those who see the dashboard', function () {
    $this->getJson('/api/pending-content')->assertUnauthorized();

    $user = User::factory()->create();
    $user->givePermissionTo(PermissionList::MANAGE_NEWS->value);
    Sanctum::actingAs($user, ['*']);

    $this->getJson('/api/pending-content')->assertForbidden();
});
