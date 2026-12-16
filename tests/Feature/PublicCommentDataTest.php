<?php

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Resources\News\ArticleResource;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\VideoItem;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->author = User::factory()->create(['email' => 'private@example.com', 'phone' => '0100000000', 'address' => 'Private street']);
    $this->article = NewsArticle::create([
        'title' => 'Article',
        'status' => NewsArticleStatus::PUBLISHED->value,
        'author_id' => $this->author->id,
        'publisher_id' => $this->author->id,
    ]);

    $create = fn (string $content, bool $active) => NewsComment::create([
        'name' => 'Visitor',
        'email' => 'private@example.com',
        'content' => $content,
        'is_active' => $active,
        'article_id' => $this->article->id,
        'author_id' => $this->author->id,
    ]);
    $this->active = $create('Active', true);
    $this->hidden = $create('Hidden', false);
});

function moderator(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionList::MANAGE_NEWS->value);

    return $user;
}

it('gives no personal data to a guest or a user without permission', function (bool $signedIn) {
    if ($signedIn) {
        Sanctum::actingAs(User::factory()->create(), ['*']);
    }

    VideoItem::create(['title' => 'Video', 'path' => 'https://example.com/v', 'publisher_id' => $this->author->id]);

    foreach ([
        '/api/news-comments',
        '/api/news-comments?pageSize=10',
        "/api/news-comments/{$this->active->id}",
        '/api/news-articles',
        '/api/news-articles?pageSize=10',
        "/api/news-articles/{$this->article->id}",
        '/api/video-items',
    ] as $url) {
        $response = $this->getJson($url)->assertOk();

        expect($response->getContent())
            ->toContain($this->author->firstname)
            ->not->toContain('private@example.com')
            ->not->toContain('0100000000')
            ->not->toContain('Private street')
            ->not->toContain('"roles"')
            ->not->toContain('accountStatus');
    }
})->with(['guest' => false, 'user' => true]);

it('hides inactive comments from a guest', function () {
    expect($this->getJson('/api/news-comments')->json('data.*.content'))->toBe(['Active'])
        ->and($this->getJson('/api/news-comments?pageSize=10')->json('data.comments.*.content'))->toBe(['Active'])
        ->and($this->getJson('/api/news-comments?pageSize=10&query=Hidden')->json('data.comments'))->toBe([]);

    $this->getJson("/api/news-comments/{$this->hidden->id}")->assertNotFound();
});

it('does not let a guest search comments by e-mail', function () {
    expect($this->getJson('/api/news-comments?pageSize=10&query=private@')->assertOk()->json('data.comments'))->toBe([]);
});

it('gives moderators every comment with its e-mail', function () {
    $this->actingAs(moderator(), 'admin');

    $response = $this->getJson('/api/news-comments?pageSize=10&query=private@')->assertOk();

    expect($response->json('data.comments'))->toHaveCount(2)
        ->and($response->json('data.comments.0.email'))->toBe('private@example.com')
        ->and($response->json('data.comments.0.author.firstname'))->toBe($this->author->firstname);

    $this->getJson("/api/news-comments/{$this->hidden->id}")->assertOk();
});

it('lets authors read their own inactive comments', function () {
    Sanctum::actingAs($this->author, ['*']);

    $this->getJson("/api/news-comments/{$this->hidden->id}")
        ->assertOk()
        ->assertJsonPath('data.email', 'private@example.com');
});

it('only includes active comments in the public article page', function () {
    Route::get('/article-page', fn () => new ArticleResource(
        $this->article->fresh()->load('comments')->loadCount('comments')
    ));

    $resolve = fn () => $this->getJson('/article-page')->assertOk()->json();

    expect($resolve()['comments'])->toHaveCount(1)
        ->and($resolve()['commentsCount'])->toBe(1);

    Sanctum::actingAs(moderator(), ['*']);

    expect($resolve()['comments'])->toHaveCount(2)
        ->and($resolve()['commentsCount'])->toBe(2);
});
