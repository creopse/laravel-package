<?php

use Creopse\Creopse\Helpers\StructureValidator;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Section;
use Illuminate\Support\Facades\File;

const FIELD = ['key' => 'name', 'type' => 'text', 'label' => 'Name'];

function makeModel(object $test, mixed $structure)
{
    return $test->artisan('creopse:make-content-model', [
        'name' => 'member',
        'intent' => 'editorial-content',
        'access-scope' => 'internal',
        '--data-structure' => json_encode($structure),
    ]);
}

it('saves a list of fields under the index key', function () {
    makeModel($this, [FIELD])->assertSuccessful();

    expect(ContentModel::firstWhere('name', 'member')->data_structure)->toEqual(['index' => [FIELD]]);
});

it('creates nothing when the fields do not have the expected attributes', function () {
    makeModel($this, ['index' => [['name' => 'name', 'title' => 'Name', 'type' => 'text']]])
        ->expectsOutputToContain('index[0]: "key" is missing. Use "key" instead of "name".')
        ->assertFailed();

    expect(ContentModel::count())->toBe(0);
});

it('keeps the current structure when the new one is invalid', function () {
    makeModel($this, ['index' => [FIELD]])->assertSuccessful();

    $this->artisan('creopse:update-content-model', ['name' => 'member', '--data-structure' => '{"fields": [{"key": "a"}]}'])
        ->assertFailed();

    expect(ContentModel::firstWhere('name', 'member')->data_structure)->toEqual(['index' => [FIELD]]);
});

it('creates neither the section nor its component with an invalid structure', function (string $option, string $json) {
    $component = base_path('resources/js/components/sections/BrokenOne.vue');

    $this->artisan('creopse:make-section', ['name' => ['BrokenOne'], $option => $json])->assertFailed();

    expect(Section::where('name', 'BrokenOne')->exists())->toBeFalse()->and(File::exists($component))->toBeFalse();
})->with([
    'invalid JSON' => ['--data-structure', '{oops'],
    'invalid field' => ['--data-structure', '[{"name": "title"}]'],
    'settings given as a list' => ['--settings-structure', '[{"key": "dark", "type": "switch", "label": "Dark"}]'],
]);

it('updates nothing in a section when one of the structures is invalid', function () {
    Section::create(['name' => 'Hero', 'title' => '{"en":"Hero"}']);

    $this->artisan('creopse:update-section', [
        'name' => 'Hero',
        '--title' => ['en:Changed'],
        '--settings-structure' => '{oops',
    ])->assertFailed();

    expect(Section::firstWhere('name', 'Hero')->title)->toContain('Hero');
});

it('says how to change a section that is already attached', function () {
    $page = Page::create(['name' => 'home', 'title' => '{"en":"Home"}']);
    $section = Section::create(['name' => 'Hero', 'title' => '{"en":"Hero"}']);
    $page->sections()->attach($section->id, ['link_id' => 'default']);

    $this->artisan('creopse:attach-page-section', ['page' => 'home', 'section' => 'Hero'])
        ->expectsOutputToContain('creopse:update-page-section-content')
        ->assertFailed();
});

it('accepts the structures the admin can display', function (array $structure, bool $hasIndex) {
    expect(StructureValidator::errors($structure, $hasIndex))->toBe([]);
})->with([
    'empty' => [[], true],
    'index only' => [['index' => [FIELD]], true],
    'index and groups' => [['index' => [], 'faq-items' => ['key' => 'faq-items', 'title' => 'FAQ', 'items' => [FIELD]]], true],
    'settings' => [['layout' => ['key' => 'layout', 'title' => 'Layout', 'items' => [FIELD]]], false],
]);

it('rejects the structures the admin cannot display', function (array $structure, bool $hasIndex) {
    expect(StructureValidator::errors($structure, $hasIndex))->not->toBe([]);
})->with([
    'index is not a list' => [['index' => FIELD], true],
    'group without items' => [['faq' => ['key' => 'faq', 'title' => 'FAQ']], true],
    'group without title' => [['faq' => ['key' => 'faq', 'items' => [FIELD]]], true],
    'same key twice' => [['index' => [FIELD, FIELD]], true],
    'field is not an object' => [['index' => ['name']], true],
    'index in settings' => [['index' => [FIELD]], false],
]);
