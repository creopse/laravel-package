<?php

use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $page = Page::create(['name' => 'Legal', 'title' => 'Legal']);
    $this->guides = ContentModel::create(['name' => 'guides', 'title' => 'Guides']);
    $this->legal = ContentModel::create(['name' => 'legal', 'title' => 'Legal']);

    Permalink::create([
        'path_prefix' => '/legal',
        'content_type' => PermalinkContentType::CONTENT_MODEL->value,
        'content_param' => 'slug',
        'content_id' => $this->legal->id,
        'page_id' => $page->id,
    ]);

    // The package registers these routes at boot, before the test data exists.
    Route::get('/legal/{id}', [DynamicPageController::class, 'getContentPage']);
    Route::get('/nowhere', [DynamicPageController::class, 'getPage']);

    // Ask for the Inertia JSON payload rather than the HTML root view.
    $this->withHeader('X-Inertia', 'true');
});

function contentItem(ContentModel $model, string $title, string $slug): ContentModelItem
{
    return ContentModelItem::create([
        'content_model_id' => $model->id,
        'title' => $title,
        'content_model_data' => ['index' => ['slug' => $slug]],
        'is_active' => true,
    ]);
}

it('does not show an item of another content model sharing the same slug', function () {
    contentItem($this->guides, 'SSH guide', 'ssh');

    $this->get('/legal/ssh')->assertNotFound()->assertJsonPath('component', 'NotFound');
});

it('shows the item of the content model of the permalink', function () {
    contentItem($this->guides, 'SSH guide', 'ssh');
    $expected = contentItem($this->legal, 'SSH terms', 'ssh');

    $this->get('/legal/ssh')
        ->assertOk()
        ->assertJsonPath('component', 'Container')
        ->assertJsonPath('props.contentModelItem.id', $expected->id);
});

it('answers 404 when a page does not exist', function () {
    $this->get('/nowhere')->assertNotFound()->assertJsonPath('component', 'NotFound');
});

it('gives the title of the item to the page', function () {
    AppInformation::updateOrCreate(['key' => 'name'], ['value' => 'Acme']);
    contentItem($this->legal, 'SSH terms', 'ssh');

    $this->get('/legal/ssh')
        ->assertOk()
        ->assertJsonPath('props.meta.title', 'SSH terms - Acme')
        ->assertJsonPath('props.meta.url', url('/legal/ssh'));
});

it('prefers the title field of the content model, in the current locale', function () {
    AppInformation::updateOrCreate(['key' => 'name'], ['value' => 'Acme']);
    app()->setLocale('fr');
    $this->legal->update(['title_field_name' => 'heading']);

    $item = contentItem($this->legal, 'Internal name', 'ssh');
    $item->update(['content_model_data' => ['index' => [
        'slug' => 'ssh',
        'heading' => json_encode(['en' => 'SSH terms', 'fr' => 'Conditions SSH']),
    ]]]);

    $this->get('/legal/ssh')->assertOk()->assertJsonPath('props.meta.title', 'Conditions SSH - Acme');
});

it('falls back to the item title when the title field is empty', function () {
    AppInformation::updateOrCreate(['key' => 'name'], ['value' => 'Acme']);
    $this->legal->update(['title_field_name' => 'heading']);
    contentItem($this->legal, json_encode(['en' => 'SSH terms']), 'ssh');

    $this->get('/legal/ssh')->assertOk()->assertJsonPath('props.meta.title', 'SSH terms - Acme');
});

it('gives the page of an unknown address what every page needs to show', function () {
    $this->get('/no/such/address')
        ->assertNotFound()
        ->assertJsonPath('component', 'NotFound')
        ->assertJsonPath('props.config.app.apiUrl', config('app.url').'/api')
        ->assertJsonStructure(['props' => [
            'config' => ['app', 'frontend' => ['storageEncryptionKey', 'langKey']],
            'appInformation', 'menus', 'menuLocations', 'contentModels', 'permalinks', 'defaultMeta',
        ]]);
});
