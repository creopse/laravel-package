<?php

// The images themselves never change: lighter copies are created next to them.

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\ImageVariants;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function image_bytes(string $format, int $width, int $height = 100, int $red = 200): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, $red, 30, 30));
    ob_start();
    ("image{$format}")($image);

    return (string) ob_get_clean();
}

function stored_size(string $path): array
{
    return getimagesizefromstring(Storage::disk('public')->get($path));
}

beforeEach(function () {
    Storage::fake('public');
    $this->disk = Storage::disk('public');
});

function sign_in_as_media_manager(): void
{
    $user = User::factory()->create();
    foreach (PermissionList::cases() as $permission) {
        $user->givePermissionTo($permission->value);
    }
    Sanctum::actingAs($user, ['*']);
}

it('creates WebP copies of an image sent to the library', function () {
    sign_in_as_media_manager();

    $file = $this->postJson('/api/media-files/upload', ['file' => UploadedFile::fake()->image('photo.jpg', 2400, 1200)])
        ->assertOk()
        ->json('data');

    expect(stored_size($file['path'])[0])->toBe(2400);

    foreach (['original' => 1920, 'large' => 1024, 'medium' => 768, 'small' => 300] as $size => $width) {
        [$real, $height, $type] = stored_size("thumbnails/webp/{$size}/{$file['path']}.webp");
        expect([$real, $height, $type])->toBe([$width, $width / 2, IMAGETYPE_WEBP]);
    }

    expect(stored_size('thumbnails/small/'.basename($file['path'])))->toMatchArray([0 => 300, 2 => IMAGETYPE_JPEG])
        ->and($file['thumbnailUrl'])->toEndWith("thumbnails/webp/medium/{$file['path']}.webp");
});

it('creates them for the generic uploads, and again when the file is replaced', function () {
    sign_in_as_media_manager();

    $path = $this->postJson('/api/file/upload', ['file' => UploadedFile::fake()->image('a.png', 400, 200)])->assertOk()->json('data.path');
    expect(stored_size(ImageVariants::webpPath($path, 'original'))[0])->toBe(400);

    $this->postJson('/api/file/replace', ['current_path' => $path, 'file' => UploadedFile::fake()->image('b.png', 500, 100)])->assertOk();
    expect(stored_size(ImageVariants::webpPath($path, 'original'))[0])->toBe(500);

    $this->postJson('/api/file/delete', ['path' => $path])->assertOk();
    expect($this->disk->allFiles())->toBe([]);
});

it('never enlarges an image, and keeps transparency', function () {
    $image = imagecreatetruecolor(200, 50);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);
    $this->disk->put('logos/logo.PNG', ob_get_clean());

    expect(app(ImageVariants::class)->generate('logos/logo.PNG')['error'])->toBeNull();

    $copy = imagecreatefromstring($this->disk->get('thumbnails/webp/large/logos/logo.PNG.webp'));
    expect(imagesx($copy))->toBe(200)
        ->and(imagecolorsforindex($copy, imagecolorat($copy, 5, 5))['alpha'])->toBe(127);
});

it('does not mix two images that have the same name', function () {
    $this->disk->put('a/photo.jpg', image_bytes('jpeg', 100));
    $this->disk->put('b/photo.jpg', image_bytes('jpeg', 150));

    $this->artisan('creopse:generate-thumbnails')->assertSuccessful();

    expect(stored_size('thumbnails/webp/original/a/photo.jpg.webp')[0])->toBe(100)
        ->and(stored_size('thumbnails/webp/original/b/photo.jpg.webp')[0])->toBe(150);
});

it('keeps a WebP image as it is in its size', function () {
    $this->disk->put('photo.webp', $bytes = image_bytes('webp', 1200));

    app(ImageVariants::class)->generate('photo.webp');

    expect($this->disk->get('thumbnails/webp/original/photo.webp.webp'))->toBe($bytes)
        ->and(stored_size('thumbnails/webp/large/photo.webp.webp')[0])->toBe(1024);
});

it('leaves out the images that would lose their animation or their colors', function (string $name, string $bytes) {
    $this->disk->put($name, $bytes);

    expect(app(ImageVariants::class)->generate($name)['error'])->toBeNull()
        ->and($this->disk->allFiles('thumbnails/webp'))->toBe([]);
})->with([
    'GIF' => fn () => ['a.gif', image_bytes('gif', 100)],
    'animated PNG' => fn () => ['a.png', substr_replace(image_bytes('png', 100), 'acTL', 33, 0)],
    'animated WebP' => fn () => ['a.webp', substr_replace(image_bytes('webp', 100), 'ANIM', 12, 0)],
    'photo with another color profile' => fn () => ['a.jpg', substr_replace(image_bytes('jpeg', 100), "\xFF\xE2\x00\x1AICC_PROFILE\0Display P3", 2, 0)],
]);

it('creates only what is missing or out of date', function () {
    $this->disk->put('photo.jpg', image_bytes('jpeg', 1100));
    $variants = app(ImageVariants::class);

    expect($variants->generate('photo.jpg'))->toMatchArray(['generated' => 7, 'skipped' => 0])
        ->and($variants->generate('photo.jpg'))->toMatchArray(['generated' => 0, 'skipped' => 7])
        ->and($variants->generate('photo.jpg', true)['generated'])->toBe(7);

    $this->disk->delete('thumbnails/webp/medium/photo.jpg.webp');
    expect($variants->generate('photo.jpg')['generated'])->toBe(1);

    touch($this->disk->path('photo.jpg'), time() + 60);
    expect($variants->generate('photo.jpg')['generated'])->toBe(7);
});

it('goes on after an image that cannot be read, or too large for the server', function () {
    $this->disk->put('broken.jpg', 'not an image');
    $this->disk->put('good.jpg', image_bytes('jpeg', 100));

    $this->artisan('creopse:generate-thumbnails')->expectsOutputToContain('broken.jpg')->assertSuccessful();
    $this->disk->assertExists('thumbnails/webp/original/good.jpg.webp');

    // The size written in the header of the file, without its pixels
    $huge = substr_replace(image_bytes('png', 10), pack('N2', 60000, 60000), 16, 8);
    $this->disk->put('huge.png', $huge);
    $limit = ini_set('memory_limit', '1G');
    expect(app(ImageVariants::class)->generate('huge.png')['error'])->toContain('60000 x 60000');
    ini_set('memory_limit', $limit);
});

it('can be turned off', function () {
    config(['creopse.images.webp' => false]);
    $this->disk->put('photo.jpg', image_bytes('jpeg', 100));

    app(ImageVariants::class)->generate('photo.jpg');

    expect($this->disk->allFiles('thumbnails/webp'))->toBe([]);
    $this->disk->assertExists('thumbnails/small/photo.jpg');
});

it('deletes the copies along with the file', function () {
    sign_in_as_media_manager();
    $this->disk->put('photos/logo.jpg', image_bytes('jpeg', 100));
    $this->disk->put('other/logo.jpg', image_bytes('jpeg', 100));
    $this->artisan('creopse:generate-thumbnails')->assertSuccessful();
    $name = str_repeat('aB3d', 10).'.jpg';
    $this->disk->put("uploads/$name", image_bytes('jpeg', 100));
    app(ImageVariants::class)->generate("uploads/$name");

    $this->postJson('/api/media-files/delete', ['path' => 'photos/logo.jpg'])->assertOk();
    $this->postJson('/api/media-files/delete', ['path' => "uploads/$name"])->assertOk();

    $left = $this->disk->allFiles();
    expect(array_filter($left, fn ($file) => str_contains($file, 'photos/') || str_contains($file, $name)))->toBe([]);
    $this->disk->assertExists(['thumbnails/webp/original/other/logo.jpg.webp', 'thumbnails/small/logo.jpg']);
});

it('gives the library the thumbnail of a video, once it exists', function () {
    sign_in_as_media_manager();
    $video = MediaFile::create(['name' => 'clip', 'path' => 'uploads/clip.mp4', 'size' => 1, 'type' => 3]);

    expect($this->getJson("/api/media-files/{$video->id}")->json('data.thumbnailUrl'))->toBeNull();

    $this->disk->put('thumbnails/video/clip.jpg', 'x');
    expect($this->getJson("/api/media-files/{$video->id}")->json('data.thumbnailUrl'))->toEndWith('thumbnails/video/clip.jpg');
});
