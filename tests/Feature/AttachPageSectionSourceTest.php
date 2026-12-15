<?php

use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;

beforeEach(function () {
    $this->home = Page::create(['name' => 'home', 'title' => 'Home']);
    $this->about = Page::create(['name' => 'about', 'title' => 'About']);
    Section::create(['name' => 'CardGrid', 'title' => 'Card grid']);
});

it('makes a new instance display its own data', function (array $options) {
    $this->artisan('creopse:attach-page-section', [
        'page' => 'home',
        'section' => 'CardGrid',
        '--link-id' => 'services',
        ...$options,
    ])->assertExitCode(0);

    $pivot = PageSection::where('link_id', 'services')->sole();

    expect($pivot->data_source_page_id)->toBe($this->home->id)
        ->and($pivot->data_source_link_id)->toBe('services');
})->with([
    'plain artisan call' => [[]],
    // @creopse/cli always passes this option
    'call from the CLI' => [['--source-link-id' => 'default']],
]);

it('sources the data from another page when asked to', function () {
    $this->artisan('creopse:attach-page-section', [
        'page' => 'about',
        'section' => 'CardGrid',
        '--link-id' => 'services',
        '--source-page' => 'home',
        '--source-link-id' => 'top',
    ])->assertExitCode(0);

    $pivot = PageSection::where('link_id', 'services')->sole();

    expect($pivot->data_source_page_id)->toBe($this->home->id)
        ->and($pivot->data_source_link_id)->toBe('top');
});
