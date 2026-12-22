<?php

use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

function searchFor(string $query, PermissionList ...$permissions): array
{
    $user = User::factory()->create(['firstname' => 'Searching', 'lastname' => 'Person', 'email' => fake()->unique()->safeEmail()]);
    $user->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions));
    Sanctum::actingAs($user, ['*']);

    return test()->getJson('/api/search?query='.urlencode($query))->assertOk()->json('data');
}

function searchedArticle(string $title): NewsArticle
{
    return NewsArticle::create(['title' => $title, 'content' => '{"en":"Text"}', 'status' => 1]);
}

it('finds an article in any language, whatever the capitals and the accents', function () {
    searchedArticle('{"fr":"Été à Lomé","en":"Summer in Lome"}');

    foreach (['ete a lome', 'ÉTÉ', 'lomé', 'summer', 'Lomé été'] as $query) {
        expect(array_column(searchFor($query, PermissionList::MANAGE_NEWS)['articles'], 'title'))
            ->toBe(['{"fr":"Été à Lomé","en":"Summer in Lome"}'], $query);
    }

    // The trash is not searched, and any alphabet is
    searchedArticle('{"fr":"Été perdu"}')->delete();
    searchedArticle('{"en":"Лето"}');

    expect(searchFor('ete', PermissionList::MANAGE_NEWS)['articles'])->toHaveCount(1)
        ->and(searchFor('лето', PermissionList::MANAGE_NEWS)['articles'])->toHaveCount(1);

    // The codes of the languages are not part of the title
    expect(searchFor('fr', PermissionList::MANAGE_NEWS)['articles'])->toBe([])
        ->and(searchFor('lomé winter', PermissionList::MANAGE_NEWS)['articles'])->toBe([]);
});

it('gives the closest titles first, and only a few', function () {
    foreach (['Our workshop', 'Preworkshop', 'Workshop news', 'A workshop'] as $title) {
        searchedArticle(json_encode(['en' => $title]));
    }

    $titles = fn () => array_map(fn ($article) => json_decode($article['title'])->en, searchFor('workshop', PermissionList::MANAGE_NEWS)['articles']);

    expect($titles())->toBe(['Workshop news', 'A workshop', 'Our workshop', 'Preworkshop']);

    foreach (range(1, 4) as $number) {
        searchedArticle(json_encode(['en' => "Workshop {$number}"]));
    }

    expect($titles())->toHaveCount(5);
});

it('finds the pages, the menus, the models and their items', function () {
    $page = Page::create(['name' => 'about', 'title' => '{"en":"Garden page"}']);
    $menu = Menu::create(['name' => 'main', 'title' => '{"en":"Garden menu"}']);
    $model = ContentModel::create(['name' => 'plants', 'title' => '{"en":"Garden plants"}', 'title_field_name' => 'label']);
    $item = ContentModelItem::create([
        'content_model_id' => $model->id, 'title' => 'One', 'created_by_type' => ItemCreatorType::ADMIN,
        'content_model_data' => ['index' => ['label' => 'Garden rose', 'text' => str_repeat('garden ', 100), 'price' => 3]],
    ]);

    $found = searchFor('garden', PermissionList::VIEW_CONTENT);

    expect($found['pages'])->toBe([['id' => $page->id, 'title' => '{"en":"Garden page"}', 'slug' => $page->slug]])
        ->and(array_column($found['menus'], 'id'))->toBe([$menu->id])
        ->and(array_column($found['contentModels'], 'id'))->toBe([$model->id])
        ->and($found['items'][0])->toMatchArray([
            'id' => $item->id,
            // Not the long texts, nor the numbers
            'contentModelData' => ['index' => ['label' => 'Garden rose']],
            'contentModel' => ['id' => $model->id, 'title' => '{"en":"Garden plants"}', 'titleFieldName' => 'label'],
        ]);
});

it('finds a user by name or e-mail address, and a file by its name', function () {
    $user = User::factory()->create(['firstname' => 'Awa', 'lastname' => 'Mensah', 'email' => 'awa_m@example.com']);
    User::factory()->create(['firstname' => 'Awax', 'lastname' => 'Other', 'email' => 'awaxm@example.com']);
    $file = MediaFile::create(['name' => 'beach_100%.jpg', 'path' => 'beach.jpg', 'type' => 2, 'size' => 10, 'mime_type' => 'image/jpeg', 'extension' => 'jpg', 'sender_id' => $user->id]);

    foreach (['mensah awa', 'Awa Mensah', 'awa_m@'] as $query) {
        expect(array_column(searchFor($query, PermissionList::VIEW_USERS)['users'], 'id'))->toBe([$user->id], $query);
    }

    $accent = User::factory()->create(['firstname' => 'Élodie', 'lastname' => 'Kpodo', 'email' => 'e.kpodo@example.com']);

    expect(array_column(searchFor('élodie', PermissionList::VIEW_USERS)['users'], 'id'))->toBe([$accent->id]);

    expect(array_column(searchFor('100%', PermissionList::VIEW_MEDIA)['media'], 'id'))->toBe([$file->id]);
});

it('looks only in what the user can read', function () {
    searchedArticle('{"en":"Secret news"}');
    Page::create(['name' => 'secret', 'title' => '{"en":"Secret page"}']);
    User::factory()->create(['firstname' => 'Secret', 'email' => 'secret@example.com']);

    $filled = fn (array $found) => array_keys(array_filter($found));

    expect($filled(searchFor('secret')))->toBe([])
        ->and($filled(searchFor('secret', PermissionList::VIEW_CONTENT)))->toBe(['pages'])
        ->and($filled(searchFor('secret', PermissionList::EDIT_ARTICLE)))->toBe(['articles'])
        ->and($filled(searchFor('secret', PermissionList::VIEW_USERS)))->toBe(['users'])
        ->and($filled(searchFor(' ', PermissionList::VIEW_CONTENT, PermissionList::MANAGE_NEWS)))->toBe([]);
});

it('is closed to visitors, and refuses nothing odd', function () {
    $this->getJson('/api/search?query=a')->assertUnauthorized();

    searchFor('', PermissionList::MANAGE_NEWS);
    $this->getJson('/api/search?query[]=a')->assertOk();
    $this->getJson('/api/search?query='.str_repeat('a', 5000))->assertOk();
});
