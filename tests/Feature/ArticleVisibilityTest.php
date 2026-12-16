<?php

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->author = User::factory()->create();

    $create = fn (string $title, NewsArticleStatus $status, mixed $publishedAt = null) => NewsArticle::create([
        'title' => $title,
        'content' => 'same topic',
        'status' => $status->value,
        'is_headline' => true,
        'published_at' => $publishedAt,
        'author_id' => $this->author->id,
    ]);

    $this->published = $create('Topic published', NewsArticleStatus::PUBLISHED);
    $this->draft = $create('Topic draft', NewsArticleStatus::DRAFT);
    $this->scheduled = $create('Topic scheduled', NewsArticleStatus::PUBLISHED, now()->addWeek());

    $ids = NewsArticle::pluck('id');
    $this->category = NewsCategory::create(['name' => 'Category']);
    $this->category->articles()->sync($ids);
    $this->tag = NewsTag::create(['name' => 'Tag']);
    $this->tag->articles()->sync($ids);
});

function articleLists(NewsCategory $category, NewsTag $tag): array
{
    return [
        'paginated' => ['/api/news-articles?pageSize=10', 'data.articles.*.title'],
        'paginated search' => ['/api/news-articles?pageSize=10&query=topic', 'data.articles.*.title'],
        'full' => ['/api/news-articles', 'data.*.title'],
        'search' => ['/api/news-articles/search/Topic', 'data.*.title'],
        'category' => ["/api/news-categories/articles/{$category->id}", 'data.articles.*.title'],
        'tag' => ["/api/news-tags/articles/{$tag->id}", 'data.articles.*.title'],
    ];
}

it('only lists published articles to a guest and to a user without permission', function (bool $signedIn) {
    if ($signedIn) {
        Sanctum::actingAs(User::factory()->create(), ['*']);
    }

    $lists = articleLists($this->category, $this->tag) + [
        'headlines' => ['/api/news-articles/headlines', 'data.*.title'],
        'limited headlines' => ['/api/news-articles/headlines/5', 'data.*.title'],
    ];

    foreach ($lists as $name => [$url, $path]) {
        expect($this->getJson($url)->assertOk()->json($path))->toBe(['Topic published'], $name);
    }

    $list = $this->postJson('/api/news-articles/list', ['ids' => NewsArticle::pluck('id')->all()])->assertOk();
    expect($list->json('data.*.title'))->toBe(['Topic published']);

    $this->getJson("/api/news-articles/{$this->published->id}")->assertOk();
    $this->getJson("/api/news-articles/{$this->draft->id}")->assertNotFound();
    $this->getJson("/api/news-articles/{$this->scheduled->id}")->assertNotFound();
})->with(['guest' => false, 'user' => true]);

it('lists every article to editors', function (PermissionList $permission) {
    $editor = User::factory()->create();
    $editor->givePermissionTo($permission->value);
    Sanctum::actingAs($editor, ['*']);

    foreach (articleLists($this->category, $this->tag) as $name => [$url, $path]) {
        expect($this->getJson($url)->assertOk()->json($path))->toHaveCount(3, $name);
    }

    $this->getJson("/api/news-articles/{$this->draft->id}")->assertOk();
})->with([PermissionList::MANAGE_NEWS, PermissionList::EDIT_ARTICLE, PermissionList::MANAGE_CONTENT]);

it('recognizes an editor signed in to the admin panel', function () {
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionList::MANAGE_NEWS->value);

    $response = $this->actingAs($editor, 'admin')->getJson('/api/news-articles?pageSize=10')->assertOk();

    expect($response->json('data.articles'))->toHaveCount(3);
});

it('keeps the status filter when searching', function () {
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionList::MANAGE_NEWS->value);
    Sanctum::actingAs($editor, ['*']);

    $url = '/api/news-articles?pageSize=10&query=topic&status='.NewsArticleStatus::DRAFT->value;

    expect($this->getJson($url)->assertOk()->json('data.articles.*.title'))->toBe(['Topic draft']);
});

it('lists authors their own articles, and nothing to a guest asking for theirs', function () {
    $url = '/api/news-articles?pageSize=10&status=10';

    expect($this->getJson($url)->assertOk()->json('data.articles'))->toBe([]);

    Sanctum::actingAs($this->author, ['*']);

    expect($this->getJson($url)->assertOk()->json('data.articles'))->toHaveCount(3);
});

it('does not expose an unpublished article through its comments', function () {
    NewsComment::create(['name' => 'A', 'email' => 'a@example.com', 'content' => 'x', 'article_id' => $this->draft->id]);

    $response = $this->getJson('/api/news-comments?pageSize=10')->assertOk();

    expect($response->json('data.comments'))->toHaveCount(1)
        ->and($response->json('data.comments.0.article'))->toBeNull();
});
