<?php

// Queries written for MySQL, the database of the sites: SQLite cannot run
// them, or gives other results. The CI runs this file with TEST_DB=mysql.

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Needs MySQL.');
    }
});

function houses(array $indexes): void
{
    $model = ContentModel::create(['name' => 'houses', 'title' => 'Houses']);

    foreach ($indexes as $title => $index) {
        ContentModelItem::create([
            'title' => $title,
            'content_model_id' => $model->id,
            'is_active' => true,
            'content_model_data' => ['index' => $index],
        ]);
    }
}

function housesFound(array $query): array
{
    return test()->get('/api/content-model/items?'.http_build_query(['contentModelName' => 'houses', ...$query]))
        ->assertOk()->json('data.*.title');
}

it('sorts the items on an indexed number', function (string $direction, array $expected) {
    houses(['Villa' => ['price' => 100], 'Hut' => ['price' => 9], 'Flat' => ['price' => 20.5]]);

    expect(housesFound(['sortBy' => 'index.price', 'sortDirection' => $direction]))->toBe($expected);
})->with([
    ['asc', ['Hut', 'Flat', 'Villa']],
    ['desc', ['Villa', 'Flat', 'Hut']],
]);

it('sorts the items on an indexed text', function () {
    houses(['Villa' => ['city' => 'Porto-Novo'], 'Hut' => ['city' => 'cotonou'], 'Flat' => ['city' => 'Élavagnon']]);

    expect(housesFound(['sortBy' => 'index.city']))->toBe(['Hut', 'Flat', 'Villa']);
});

it('compares indexed numbers as numbers', function (string $operator, mixed $value, array $expected) {
    houses(['Villa' => ['price' => 100], 'Hut' => ['price' => 9], 'Flat' => ['price' => 20]]);

    $found = housesFound(['dataFilters' => [['key' => 'price', 'value' => $value, 'operator' => $operator]], 'sortBy' => 'title']);

    expect($found)->toBe($expected);
})->with([
    ['>', 10, ['Flat', 'Villa']],
    ['<=', 20, ['Flat', 'Hut']],
    ['=', 100, ['Villa']],
    ['!=', 100, ['Flat', 'Hut']],
    ['like', 0, ['Flat', 'Villa']],
]);

it('compares indexed texts', function (string $operator, string $value, array $expected) {
    houses(['Villa' => ['city' => 'Porto-Novo', 'since' => '2020-05-01'], 'Hut' => ['city' => 'Cotonou', 'since' => '2024-01-31']]);

    $key = $operator === '>' ? 'since' : 'city';

    expect(housesFound(['dataFilters' => [['key' => $key, 'value' => $value, 'operator' => $operator]]]))->toBe($expected);
})->with([
    ['=', 'Cotonou', ['Hut']],
    ['like', 'novo', ['Villa']],
    ['>', '2022-01-01', ['Hut']],
    ['>', '2022', ['Hut']],
]);

it('compares numbers stored as texts, and booleans', function () {
    houses(['Villa' => ['zip' => '0123', 'pool' => true], 'Hut' => ['zip' => '123', 'pool' => false]]);

    expect(housesFound(['dataFilters' => [['key' => 'zip', 'value' => '0123']]]))->toBe(['Villa'])
        ->and(housesFound(['dataFilters' => [['key' => 'pool', 'value' => 'true']]]))->toBe(['Villa']);
});

it('finds a value in an indexed object or list', function (mixed $index, mixed $value) {
    houses(['Villa' => ['tags' => $index], 'Hut' => ['tags' => []]]);

    expect(housesFound(['dataFilters' => [['key' => 'tags', 'value' => $value, 'operator' => 'json_contains']]]))->toBe(['Villa']);
})->with([
    'object' => [['a' => 'sea', 'b' => 'sun'], 'sea'],
    'list' => [['sea', 'sun'], 'sun'],
    'object of ids' => [['a' => 12, 'b' => 7], 12],
    'list of ids' => [[12, 7], 7],
    'list of ids stored as texts' => [['12', '7'], 7],
    'list of prices' => [[1.5, 2], 1.5],
]);

it('searches the items in their data', function (string $search) {
    houses(['Villa' => ['city' => 'Élavagnon'], 'Hut' => ['city' => 'Cotonou']]);

    expect(housesFound(['query' => $search]))->toBe(['Villa']);
})->with(['villa', 'Élava', 'VAGNON']);

it('still finds the accents of the items saved before the 0.3', function (string $search) {
    houses(['Villa' => [], 'Hut' => []]);
    DB::table('content_model_items')->where('title', 'Villa')->update(['content_model_data' => '{"index":{"city":"\u00c9lavagnon, \u00e9t\u00e9"}}']);

    expect(housesFound(['query' => $search]))->toBe(['Villa']);
})->with(['Élavagnon', 'été']);

it('lists the months of the articles and of the files', function () {
    $editor = User::factory()->create();

    foreach (['2026-01-31', '2025-12-01', '2026-01-02'] as $day) {
        NewsArticle::create(['title' => $day, 'status' => NewsArticleStatus::PUBLISHED->value, 'author_id' => $editor->id, 'publisher_id' => $editor->id])
            ->forceFill(['created_at' => $day])->saveQuietly();
        MediaFile::create(['name' => $day, 'path' => $day, 'size' => 1])->forceFill(['created_at' => $day])->saveQuietly();
    }

    $editor->givePermissionTo(array_column(PermissionList::cases(), 'value'));
    Sanctum::actingAs($editor, ['*']);

    foreach (['/api/news-articles/list/months', '/api/media-files/list/months'] as $url) {
        expect($this->get($url)->assertOk()->json('data'))->toBe(['2026-01', '2025-12']);
    }
});

it('keeps an article longer than 64 KB', function () {
    $content = str_repeat('Un long texte. ', 10000);
    $article = NewsArticle::create(['title' => 'Long', 'content' => $content, 'status' => NewsArticleStatus::DRAFT->value]);

    expect($article->fresh()->content)->toBe($content);
});
