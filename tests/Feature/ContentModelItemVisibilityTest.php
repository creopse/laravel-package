<?php

// SEC: the public content item routes used to give anyone the items waiting
// for moderation (what visitors typed in the forms of the site) and the
// contact details of their authors, and to let anyone edit or delete them.

use Creopse\Creopse\Enums\ContentModel\AccessScope;
use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->contentModel = ContentModel::create([
        'name' => 'contact',
        'title' => 'Contact',
        'access_scope' => AccessScope::USER_EDITABLE->value,
    ]);
    $this->author = User::factory()->create(['email' => 'author@example.test']);
});

function submittedItem(array $attributes = []): ContentModelItem
{
    return ContentModelItem::create(array_merge([
        'content_model_id' => test()->contentModel->id,
        'title' => 'Submitted',
        'content_model_data' => ['index' => ['message' => 'private message']],
        'is_active' => false,
        'created_by_type' => ItemCreatorType::USER->value,
        'created_by' => test()->author->id,
    ], $attributes));
}

it('hides inactive items from guests and other users', function (bool $signedIn, string $url) {
    $item = submittedItem();
    $active = submittedItem(['title' => 'Active', 'is_active' => true]);

    if ($signedIn) {
        Sanctum::actingAs(User::factory()->create(), ['*']);
    }

    $response = $this->getJson('/api/content-model/items'.$url)->assertOk();
    $items = $response->json('data.items') ?? $response->json('data');

    expect(array_column($items, 'id'))->toBe($url === '?isActive=false' ? [] : [$active->id]);
    $this->getJson("/api/content-model/items/{$item->id}")->assertNotFound();
})->with([false, true])->with(['', '?pageSize=10', '?isActive=false']);

it('shows every item to content editors, with its author', function (PermissionList $permission) {
    $item = submittedItem();
    $editor = User::factory()->create();
    $editor->givePermissionTo($permission->value);
    Sanctum::actingAs($editor, ['*']);

    $this->getJson('/api/content-model/items')
        ->assertOk()
        ->assertJsonPath('data.0.id', $item->id)
        ->assertJsonPath('data.0.createdByUser.email', 'author@example.test');
    $this->getJson("/api/content-model/items/{$item->id}")->assertOk();
})->with([PermissionList::VIEW_CONTENT, PermissionList::MANAGE_CONTENT, PermissionList::USE_VISUAL_EDITOR]);

it('shows their own inactive items to authors', function () {
    $item = submittedItem();
    Sanctum::actingAs($this->author, ['*']);

    $this->getJson('/api/content-model/items')->assertOk()->assertJsonPath('data.0.id', $item->id);
    $this->getJson("/api/content-model/items/{$item->id}")->assertOk();
});

it('does not give contact details nor hidden related items with a public item', function () {
    $item = submittedItem(['is_active' => true]);
    $related = submittedItem(['title' => 'Related', 'is_active' => true]);
    $item->relatedItems()->attach([$related->id, submittedItem(['title' => 'Hidden'])->id]);

    $response = $this->getJson("/api/content-model/items/{$item->id}")
        ->assertOk()
        ->assertJsonPath('data.createdByUser.firstname', $this->author->firstname)
        ->assertJsonCount(1, 'data.relatedItems')
        ->assertJsonPath('data.relatedItems.0.id', $related->id);

    expect($response->getContent())->not->toContain('author@example.test');
});

it('refuses to let guests and other users change an item', function (bool $signedIn, bool $sentByGuest) {
    $item = submittedItem($sentByGuest ? ['created_by' => null] : []);

    if ($signedIn) {
        Sanctum::actingAs(User::factory()->create(), ['*']);
    }

    $this->putJson("/api/content-model/user-items/{$item->id}", ['title' => 'Hacked'])->assertForbidden();
    $this->deleteJson("/api/content-model/user-items/{$item->id}")->assertForbidden();

    expect($item->fresh()->title)->toBe('Submitted');
})->with([false, true])->with([false, true]);

it('lets authors delete their own item', function () {
    $item = submittedItem();
    Sanctum::actingAs($this->author, ['*']);

    $this->deleteJson("/api/content-model/user-items/{$item->id}")->assertOk();

    expect($item->fresh())->toBeNull();
});

it('takes the author from the session, never from the request', function (bool $signedIn) {
    if ($signedIn) {
        Sanctum::actingAs($this->author, ['*']);
    }

    $this->postJson('/api/content-model/user-items', [
        'title' => 'New',
        'content_model_id' => 'contact',
        'content_model_data' => ['index' => ['message' => 'hello']],
        'created_by' => User::factory()->create()->id,
    ])->assertCreated();

    expect(ContentModelItem::sole()->created_by)->toEqual($signedIn ? $this->author->id : null);
})->with([false, true]);
