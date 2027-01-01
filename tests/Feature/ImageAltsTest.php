<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Ssr\SsrState;
use Laravel\Sanctum\Sanctum;

function imageWithAlt(string $path, ?string $alt): MediaFile
{
    return MediaFile::create(['name' => basename($path), 'path' => $path, 'type' => 1, 'size' => 1, 'alt' => $alt]);
}

/** A page at /shop that shows these values in a section */
function shopPage(array $values): void
{
    $page = Page::create(['name' => 'Shop', 'title' => '{"en":"Shop"}']);
    $section = Section::create(['name' => 'Hero', 'title' => 'Hero', 'slug' => 'hero']);
    PageSection::create(['page_id' => $page->id, 'section_id' => $section->id, 'link_id' => 'default', 'data_source_page_id' => $page->id, 'data_source_link_id' => 'default', 'data' => ['index' => $values]]);
    $menu = Menu::create(['name' => 'main', 'title' => 'Main']);
    MenuItem::create(['title' => '{"en":"Shop"}', 'path' => '/shop', 'menu_id' => $menu->id, 'page_id' => $page->id]);
    Route::middleware(HandleInertiaRequests::class)->get('/shop', [DynamicPageController::class, 'getPage']);
}

it('gives a page the texts of the images it shows, however they are written', function () {
    $alt = '{"en":"A loaf","fr":"Un pain"}';
    foreach (['images/one.png', 'images/two.jpg', 'images/three.webp', 'images/four.png'] as $path) {
        imageWithAlt($path, $alt);
    }
    imageWithAlt('images/unused.png', $alt);
    imageWithAlt('images/silent.png', null);

    shopPage([
        'photo' => 'images/one.png',
        'text' => json_encode(['en' => "<p>\n<img src=\"{{BASE_URL}}/images/two.jpg\"></p>"]),
        'address' => 'https://site.test/storage/images/three.webp',
        'lines' => "images/silent.png\nimages/four.png",
    ]);

    $props = $this->get('/shop', ['X-Inertia' => 'true'])->assertOk()->json('props');

    expect($props['imageAlts'])->toEqualCanonicalizing([
        'images/one.png' => $alt, 'images/two.jpg' => $alt, 'images/three.webp' => $alt, 'images/four.png' => $alt,
    ]);
});

it('leaves the page as it is without any text', function () {
    imageWithAlt('images/one.png', null);
    shopPage(['photo' => 'images/one.png']);

    expect($this->get('/shop', ['X-Inertia' => 'true'])->json('props'))->not->toHaveKey('imageAlts');
});

it('adds the texts to those of the page when some props only are asked', function () {
    imageWithAlt('images/one.png', '{"en":"A loaf"}');
    Route::middleware(HandleInertiaRequests::class)->get('/list', fn () => Inertia::render('Container', [
        'photos' => ['images/one.png'], 'empty' => (object) [],
    ]));

    $answer = $this->get('/list', ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Container', 'X-Inertia-Partial-Data' => 'photos,empty'])->assertOk();

    expect($answer->json('mergeProps'))->toBe(['imageAlts'])
        ->and($answer->json('props.imageAlts'))->toBe(['images/one.png' => '{"en":"A loaf"}'])
        ->and($answer->getContent())->toContain('"empty":{}');
});

it('gives them to the first page too, drawn on the server or not', function () {
    imageWithAlt('images/one.png', '{"en":"A loaf"}');
    shopPage(['photo' => 'images/one.png']);
    $folder = sys_get_temp_dir().'/creopse-views-'.uniqid();
    mkdir($folder);
    file_put_contents("{$folder}/app.blade.php", '{{ $page["props"]["imageAlts"]["images/one.png"] }} {{ $page["component"] }}');
    View::getFinder()->prependLocation($folder);

    $this->get('/shop')->assertOk()->assertSee('A loaf')->assertSee('Container');

    expect(app(SsrState::class)->page['props']['imageAlts'])->toHaveKey('images/one.png');

    unlink("{$folder}/app.blade.php");
    rmdir($folder);
});

it('says what the sharing image shows', function () {
    $head = view('creopse::head', ['page' => ['props' => [
        'defaultMeta' => ['title' => 'Shop', 'url' => 'https://site.test/shop', 'image' => 'https://site.test/storage/images/one.png'],
        'imageAlts' => ['images/one.png' => '{"en":"A \"fresh\" loaf"}'],
    ]]])->render();

    expect($head)->toContain('<meta property="og:image:alt" content="A &quot;fresh&quot; loaf" />');
});

it('changes the text of a file, and nothing else', function () {
    $file = imageWithAlt('images/one.png', null);
    $user = User::factory()->create()->givePermissionTo(PermissionList::VIEW_MEDIA->value);
    Sanctum::actingAs($user, ['*']);
    $this->putJson("/api/media-files/{$file->id}", ['alt' => '{"en":"A loaf"}'])->assertForbidden();

    $user->givePermissionTo(PermissionList::UPLOAD_MEDIA->value);
    $this->putJson("/api/media-files/{$file->id}", ['alt' => '{"en":"A loaf"}', 'path' => '../.env'])
        ->assertOk()->assertJsonPath('data.alt', '{"en":"A loaf"}')->assertJsonPath('data.path', 'images/one.png');
    $this->putJson("/api/media-files/{$file->id}", [])->assertUnprocessable();
    $this->putJson("/api/media-files/{$file->id}", ['alt' => '{"en":"","fr":" "}'])->assertOk()->assertJsonPath('data.alt', null);
});

it('takes the text of a file sent from the command line', function (string $alt) {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('loaf.png', 20, 20)->move(sys_get_temp_dir(), 'creopse-loaf.png')->getPathname();

    $this->artisan('creopse:upload-media', ['path' => $path, '--alt' => $alt])->assertSuccessful();

    expect(json_decode(MediaFile::sole()->alt, true)['en'])->toBe('Un pain doré');
    unlink($path);
})->with(['Un pain doré', '{"en":"Un pain doré","fr":"Autre"}']);
