<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Events\Content\ContentUpdatedEvent;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\ContentVersion;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Section;
use Creopse\Creopse\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Storage::fake('public'));

function signInForUsages(PermissionList ...$permissions): User
{
    $user = User::factory()->create()->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions));
    Sanctum::actingAs($user, ['*']);

    return $user;
}

function storedMedia(string $folder = 'images'): MediaFile
{
    $path = UploadedFile::fake()->image('a.png')->store($folder, 'public');

    return MediaFile::create(['name' => 'a.png', 'path' => $path, 'type' => 1, 'size' => 10]);
}

function usagesOf(MediaFile $file): array
{
    return test()->getJson("/api/media-files/{$file->id}/usages")->assertOk()->json('data');
}

function replaceStored(MediaFile $file): string
{
    test()->postJson("/api/media-files/replace/{$file->id}", ['file' => UploadedFile::fake()->image('b.png')])->assertOk();

    return $file->fresh()->path;
}

it('finds a file in every kind of content', function () {
    signInForUsages(PermissionList::VIEW_MEDIA, PermissionList::VIEW_CONTENT, PermissionList::MANAGE_NEWS);
    $file = storedMedia();

    $page = Page::create(['name' => 'home', 'title' => 'Home', 'seo' => ['image' => $file->path]]);
    $section = Section::create(['name' => 'Hero', 'title' => 'Hero', 'slug' => 'hero']);
    PageSection::create(['page_id' => $page->id, 'section_id' => $section->id, 'link_id' => 'default', 'data' => ['index' => ['photo' => $file->path]]]);
    $model = ContentModel::create(['name' => 'team', 'title' => 'Team', 'slug' => 'team', 'title_field_name' => 'fullname']);
    $item = ContentModelItem::create(['content_model_id' => $model->id, 'content_model_data' => ['index' => ['fullname' => 'Jane', 'photos' => [$file->path]]]]);
    $article = NewsArticle::create(['title' => 'Opening', 'content' => "<p><img src=\"{{BASE_URL}}/{$file->path}\"></p>"]);
    AppInformation::updateOrCreate(['key' => 'logo'], ['value' => $file->path]);
    Page::create(['name' => 'other', 'title' => 'Other', 'seo' => ['image' => 'images/other.png']]);

    $found = usagesOf($file);

    expect($found)->total->toBe(5)->hidden->toBe(0)
        ->and(collect($found['usages'])->keyBy('type')->map->title->all())->toEqual([
            'page' => 'Home', 'section' => 'Hero', 'article' => 'Opening', 'item' => null, 'information' => 'logo',
        ])
        ->and(collect($found['usages'])->firstWhere('type', 'section'))->toMatchArray(['parent' => 'Home', 'slug' => $page->slug])
        ->and(collect($found['usages'])->firstWhere('type', 'item'))->toMatchArray([
            'id' => $item->id,
            'contentModelData' => ['index' => ['fullname' => 'Jane']],
            'contentModel' => ['id' => $model->id, 'title' => 'Team', 'titleFieldName' => 'fullname'],
        ]);

    $article->delete();
    expect(usagesOf($file)['total'])->toBe(4);
});

it('only counts the contents that the user cannot read', function () {
    signInForUsages(PermissionList::VIEW_MEDIA, PermissionList::MANAGE_NEWS);
    $file = storedMedia();
    Page::create(['name' => 'home', 'title' => 'Home', 'seo' => ['image' => $file->path]]);
    User::factory()->create(['avatar' => $file->path]);

    expect(usagesOf($file))->toBe(['usages' => [], 'total' => 0, 'hidden' => 2]);
});

it('keeps the usages for those who read the library', function () {
    signInForUsages(PermissionList::VIEW_USERS);

    $this->getJson('/api/media-files/'.storedMedia()->id.'/usages')->assertForbidden();
});

it('finds a file that only a draft shows', function () {
    signInForUsages(PermissionList::VIEW_MEDIA, PermissionList::VIEW_CONTENT);
    $file = storedMedia();
    $page = Page::create(['name' => 'home', 'title' => 'Home']);
    ContentDraft::create(['type' => 'page', 'key' => $page->id, 'state' => json_encode(['content' => $file->path])]);

    expect(usagesOf($file)['usages'])->toHaveCount(1)
        ->and(usagesOf($file)['usages'][0])->toMatchArray(['type' => 'page', 'title' => 'Home', 'isDraft' => true]);
});

it('does not take a longer name for the file', function () {
    signInForUsages(PermissionList::VIEW_MEDIA, PermissionList::VIEW_CONTENT);
    $file = MediaFile::create(['name' => 'a_b.png', 'path' => 'images/a_b.png', 'type' => 1, 'size' => 1]);

    foreach (['images/axb.png', 'images/a_b.png-old', 'old-images/a_b.png', 'images/big-a_b.png'] as $index => $path) {
        Page::create(['name' => "p{$index}", 'title' => "P{$index}", 'seo' => ['image' => $path]]);
    }

    expect(usagesOf($file)['total'])->toBe(0);
});

it('shows the new file everywhere once a file is replaced', function () {
    signInForUsages(PermissionList::UPLOAD_MEDIA);
    $file = storedMedia();
    $old = $file->path;
    $page = Page::create(['name' => 'home', 'title' => 'Home', 'seo' => ['image' => $old]]);
    $section = Section::create(['name' => 'Hero', 'title' => 'Hero', 'slug' => 'hero']);
    foreach (['one', 'two'] as $link) {
        PageSection::create(['page_id' => $page->id, 'section_id' => $section->id, 'link_id' => $link, 'data' => ['index' => ['photo' => $link === 'one' ? $old : 'images/other.png']]]);
    }
    $article = NewsArticle::create(['title' => 'Opening', 'featured_image' => $old, 'content' => "<p>é <img src=\"{{BASE_URL}}/{$old}\"></p>"]);
    $version = ContentVersion::create(['type' => 'page', 'key' => $page->id, 'state' => ['seo' => ['image' => $old]]]);
    $draft = ContentDraft::create(['type' => 'page', 'key' => $page->id, 'state' => json_encode(['nested' => json_encode(['image' => "text\n{$old}"])])]);
    DB::table('pages')->update(['updated_at' => '2026-01-01 00:00:00']);
    Event::fake([ContentUpdatedEvent::class]);

    $new = replaceStored($file);

    expect($new)->not->toBe($old)->toStartWith('images/')
        ->and($page->fresh()->seo['image'])->toBe($new)
        ->and($page->fresh()->updated_at->isToday())->toBeTrue()
        ->and(PageSection::where('link_id', 'one')->sole()->data['index']['photo'])->toBe($new)
        ->and(PageSection::where('link_id', 'two')->sole()->data['index']['photo'])->toBe('images/other.png')
        ->and($article->fresh()->featured_image)->toBe($new)
        ->and($article->fresh()->content)->toBe("<p>é <img src=\"{{BASE_URL}}/{$new}\"></p>")
        ->and($version->fresh()->state['seo']['image'])->toBe($new)
        ->and(json_decode(json_decode($draft->fresh()->state, true)['nested'], true)['image'])->toBe("text\n{$new}");

    Storage::disk('public')->assertExists($new);
    Storage::disk('public')->assertMissing($old);
    Event::assertDispatched(ContentUpdatedEvent::class, fn ($event) => $event->type === 'page' && $event->id === $page->id);
    Event::assertDispatched(ContentUpdatedEvent::class, fn ($event) => $event->type === 'article');
});

it('replaces a file from the command line, in the contents too', function () {
    $file = storedMedia('branding');
    AppInformation::updateOrCreate(['key' => 'logo'], ['value' => $file->path]);

    $image = UploadedFile::fake()->image('b.png');
    $this->artisan('creopse:replace-media', ['id' => $file->id, 'path' => $image->getRealPath()])->assertSuccessful();

    expect($file->fresh()->path)->toStartWith('branding/')
        ->and(AppInformation::where('key', 'logo')->value('value'))->toBe($file->fresh()->path);
});

it('gives the file to those who read the library', function () {
    $file = storedMedia();

    signInForUsages(PermissionList::VIEW_USERS);
    $this->getJson("/api/media-files/{$file->id}/download")->assertForbidden();

    signInForUsages(PermissionList::VIEW_MEDIA);
    $this->get("/api/media-files/{$file->id}/download")->assertOk()->assertHeader('content-type', 'image/png')->assertDownload();

    Storage::disk('public')->delete($file->path);
    $this->getJson("/api/media-files/{$file->id}/download")->assertNotFound();
});
