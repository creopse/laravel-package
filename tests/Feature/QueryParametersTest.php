<?php

// getJson() sends a JSON content type, which makes ConvertRequestToSnakeCase
// skip the query string. get() is what fetch() or curl send.

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MenuLocation;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // Only content editors read the inactive items
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionList::MANAGE_CONTENT->value);
    Sanctum::actingAs($editor, ['*']);

    $this->guides = ContentModel::create(['name' => 'guides', 'title' => 'Guides']);
    $this->legal = ContentModel::create(['name' => 'legal', 'title' => 'Legal']);

    foreach (['B', 'A', 'C'] as $title) {
        ContentModelItem::create(['title' => $title, 'content_model_id' => $this->guides->id, 'is_active' => $title !== 'C']);
    }
    ContentModelItem::create(['title' => 'Terms', 'content_model_id' => $this->legal->id, 'is_active' => true]);
});

dataset('request kinds', ['plain' => 'get', 'JSON' => 'getJson']);

it('filters and sorts content model items', function (string $method) {
    $url = '/api/content-model/items?contentModelName=guides&isActive=true&sortBy=title&sortDirection=desc';

    expect($this->{$method}($url)->assertOk()->json('data.*.title'))->toBe(['B', 'A']);

    $byId = $this->{$method}('/api/content-model/items?contentModelId='.$this->legal->id)->assertOk();

    expect($byId->json('data.*.title'))->toBe(['Terms']);
})->with('request kinds');

it('paginates content model items', function (string $method) {
    $response = $this->{$method}('/api/content-model/items?contentModelName=guides&sortBy=title&pageSize=2&page=2')
        ->assertOk();

    expect($response->json('data.items.*.title'))->toBe(['C'])
        ->and($response->json('data.meta.total'))->toBe(3)
        ->and($response->json('data.meta.perPage'))->toBe(2);
})->with('request kinds');

it('applies nested data filters', function (string $method) {
    ContentModelItem::where('title', 'A')->sole()->update(['content_model_data' => ['index' => ['city' => 'Cotonou']]]);

    $query = http_build_query(['dataFilters' => [['key' => 'city', 'value' => 'Cotonou']]]);

    expect($this->{$method}('/api/content-model/items?'.$query)->assertOk()->json('data.*.title'))->toBe(['A']);
})->with('request kinds');

it('paginates the resources sharing the CRUD trait', function (string $method) {
    MenuLocation::create(['name' => 'Header', 'description' => 'Top']);
    MenuLocation::create(['name' => 'Footer', 'description' => 'Bottom']);

    $response = $this->{$method}('/api/menu-locations?pageSize=1')->assertOk();

    expect($response->json('data.items'))->toHaveCount(1)
        ->and($response->json('data.meta.total'))->toBe(2);
})->with('request kinds');

it('returns the full list when the page size is invalid', function (string $pageSize) {
    $response = $this->get('/api/content-model/items?contentModelName=guides&'.$pageSize)->assertOk();

    expect($response->json('data.*.title'))->toHaveCount(3);
})->with(['pageSize=abc', 'pageSize=0', 'pageSize=-5', 'pageSize[]=2']);
