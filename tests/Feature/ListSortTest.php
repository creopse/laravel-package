<?php

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->admin = User::factory()->create(['firstname' => 'Bola', 'lastname' => 'Sow', 'account_status' => AccountStatus::ENABLED->value]);
    $this->admin->givePermissionTo(PermissionList::MANAGE_NEWS->value);
    $this->admin->assignRole('admin');
    Sanctum::actingAs($this->admin, ['*']);

    User::factory()->create(['firstname' => 'Awa', 'lastname' => 'Zinsou', 'account_status' => AccountStatus::ENABLED->value]);
    User::factory()->create(['firstname' => 'Awa', 'lastname' => 'Adjo', 'account_status' => AccountStatus::DISABLED->value]);

    $article = NewsArticle::create([
        'title' => 'Article',
        'status' => NewsArticleStatus::PUBLISHED->value,
        'author_id' => $this->admin->id,
        'publisher_id' => $this->admin->id,
    ]);

    foreach (['Beta' => true, 'Alpha' => false, 'Gamma' => true] as $content => $active) {
        NewsComment::create(['name' => 'Visitor', 'email' => 'v@example.com', 'content' => $content, 'is_active' => $active, 'article_id' => $article->id]);
    }
});

dataset('sort request kinds', ['plain' => 'get', 'JSON' => 'getJson']);

it('sorts the users over all the pages', function (string $method) {
    $names = fn (string $query) => $this->{$method}('/api/users?pageSize=2&'.$query)->assertOk()->json('data.users.*.fullname');

    expect($names('sortBy=name'))->toBe(['Awa Adjo', 'Awa Zinsou'])
        ->and($names('sortBy=name&page=2'))->toBe(['Bola Sow'])
        ->and($names('sortBy=name&sortDirection=desc'))->toBe(['Bola Sow', 'Awa Zinsou'])
        ->and($names('page=1'))->toBe(['Bola Sow', 'Awa Zinsou']);
})->with('sort request kinds');

it('sorts the comments, the newest first by default', function (string $method) {
    $contents = fn (string $query) => $this->{$method}('/api/news-comments?pageSize=10&'.$query)->assertOk()->json('data.comments.*.content');

    expect($contents('sortBy=content'))->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and($contents('sortBy=content&sortDirection=desc'))->toBe(['Gamma', 'Beta', 'Alpha'])
        ->and($contents('sortBy=isActive'))->toBe(['Alpha', 'Gamma', 'Beta'])
        ->and($contents(''))->toBe(['Gamma', 'Alpha', 'Beta']);
})->with('sort request kinds');

it('ignores an order that is not offered', function (string $sortBy) {
    $default = $this->get('/api/users?pageSize=10')->json('data.users.*.id');

    expect($this->get('/api/users?pageSize=10&sortDirection=desc&'.$sortBy)->assertOk()->json('data.users.*.id'))->toBe($default);
})->with(['sortBy=password', 'sortBy=id;drop', 'sortBy[]=name']);
