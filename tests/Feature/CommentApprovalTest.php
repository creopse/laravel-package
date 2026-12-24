<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsComment;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Notifications\UserCreateComment;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

const APPROVAL_MIGRATION = __DIR__.'/../../database/migrations/2026_12_24_100000_add_comment_approval_and_newsletter_confirmation.php';

function approveComments(bool $on): void
{
    AppSetting::updateOrCreate(['key' => AppSetting::APPROVE_COMMENTS], ['value' => $on ? '1' : '0']);
}

function asNewsManager(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([PermissionList::MANAGE_NEWS->value, PermissionList::VIEW_DASHBOARD->value]);
    Sanctum::actingAs($user, ['*']);

    return $user;
}

beforeEach(function () {
    $this->article = NewsArticle::create(['title' => '{"en":"News"}', 'content' => '{"en":"Text"}', 'status' => 3]);
    $this->send = fn (string $content = 'Hello') => $this->postJson('/api/news-comments', [
        'name' => 'Bob', 'email' => 'bob@site.test', 'content' => $content, 'article_id' => $this->article->id, 'is_active' => true,
    ])->assertCreated();
});

it('keeps a comment until a moderator publishes it', function () {
    ($this->send)()->assertJsonPath('data.isActive', false)->assertJsonPath('data.isAwaitingApproval', true);
    expect($this->getJson('/api/news-comments')->json('data'))->toBe([]);

    asNewsManager();
    $id = NewsComment::sole()->id;
    $this->putJson("/api/news-comments/{$id}", ['isActive' => true])->assertOk();

    expect($this->getJson('/api/news-comments?pageSize=5&status=awaiting')->json('data.comments'))->toBe([]);
    app('auth')->forgetGuards();
    expect($this->getJson('/api/news-comments')->json('data.*.content'))->toBe(['Hello']);
});

it('shows a comment at once when the site does not ask for an approval', function () {
    approveComments(false);

    ($this->send)()->assertJsonPath('data.isActive', true)->assertJsonPath('data.isAwaitingApproval', false);
    expect($this->getJson('/api/news-comments')->json('data.*.content'))->toBe(['Hello']);
});

it('does not ask moderators to approve their own comments', function () {
    asNewsManager();

    ($this->send)()->assertJsonPath('data.isActive', true);
});

it('no longer counts a comment that a moderator has hidden', function () {
    asNewsManager();
    $hidden = NewsComment::create(['content' => 'Hidden', 'article_id' => $this->article->id, 'is_active' => true]);
    $waiting = NewsComment::create(['content' => 'Waiting', 'article_id' => $this->article->id, 'is_active' => false]);
    $this->putJson("/api/news-comments/{$hidden->id}", ['isActive' => false])->assertJsonPath('data.isAwaitingApproval', false);

    // A corrected text still waits
    $this->putJson("/api/news-comments/{$waiting->id}", ['content' => 'Still waiting'])->assertJsonPath('data.isAwaitingApproval', true);

    expect($this->getJson('/api/news-comments?pageSize=5&status=awaiting')->json('data.comments.*.content'))->toBe(['Still waiting'])
        ->and($this->getJson('/api/pending-content')->json('data.comments'))->toMatchArray(['total' => 1, 'toApprove' => true]);

    // Left hidden on purpose
    $this->putJson("/api/news-comments/{$waiting->id}", ['isActive' => false])->assertJsonPath('data.isAwaitingApproval', false);
});

it('tells moderators that the comment waits for them', function () {
    ($this->send)();
    $text = fn () => (new UserCreateComment(NewsComment::sole()->id, $this->article->id))->toArray(new stdClass)['content'];

    expect($text())->toContain('waits for your approval');

    NewsComment::sole()->update(['is_active' => true]);
    expect($text())->not->toContain('waits for your approval');
});

it('changes nothing on a site already in use', function (bool $inUse) {
    $migration = require APPROVAL_MIGRATION;
    NewsComment::create(['content' => 'Hidden', 'article_id' => $this->article->id, 'is_active' => false]);
    $migration->down();
    User::query()->forceDelete();
    $inUse && User::factory()->create();

    $migration->up();

    expect(AppSetting::isOn(AppSetting::APPROVE_COMMENTS, true))->toBe(! $inUse)
        ->and(AppSetting::isOn(AppSetting::CONFIRM_NEWSLETTER, true))->toBe(! $inUse)
        ->and(NewsComment::awaitingApproval()->count())->toBe(0)
        ->and(Schema::hasColumns('newsletter_emails', ['confirmation_sent_at', 'confirmed_at']))->toBeTrue();
})->with(['in use' => true, 'new' => false]);
