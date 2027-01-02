<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

function signInToMedia(PermissionList ...$permissions): void
{
    Sanctum::actingAs(
        User::factory()->create()->givePermissionTo(array_map(fn ($permission) => $permission->value, $permissions)),
        ['*'],
    );
}

function libraryFile(string $name, ?string $createdAt = null): MediaFile
{
    $file = MediaFile::create(['name' => $name, 'path' => "uploads/{$name}", 'type' => 1, 'mime_type' => 'image/png', 'extension' => 'png', 'size' => 10]);
    $file->forceFill(['created_at' => $createdAt ?? now()])->save();

    return $file;
}

it('only deletes for good a file that is in the trash', function () {
    signInToMedia(PermissionList::DELETE_MEDIA);
    $kept = libraryFile('kept.png');
    $trashed = libraryFile('trashed.png');
    $trashed->delete();

    $this->deleteJson("/api/media-files/force/{$kept->id}")->assertStatus(409);
    $this->deleteJson("/api/media-files/force/{$trashed->id}")->assertOk();

    expect(MediaFile::withTrashed()->pluck('name')->all())->toBe(['kept.png']);
});

it('lists each month once, latest first', function () {
    signInToMedia(PermissionList::VIEW_MEDIA);
    libraryFile('a.png', '2026-10-31 23:59:59');
    libraryFile('b.png', '2026-12-01 00:00:00');
    libraryFile('c.png', '2026-12-20 10:00:00');
    libraryFile('d.png', '2025-12-20 10:00:00');

    $this->getJson('/api/media-files/list/months')
        ->assertOk()
        ->assertJsonPath('data', ['2026-12', '2026-10', '2025-12']);
});

it('tells the limits of an upload', function () {
    config(['creopse.uploads.max_size' => 100]);
    signInToMedia(PermissionList::UPLOAD_MEDIA);

    $limits = $this->getJson('/api/media-files/upload/limits')->assertOk()->json('data');

    expect($limits['maxSize'])->toBe(100 * 1024)
        ->and($limits['blockedExtensions'])->toContain('php', 'html');
});

it('tells the limit of PHP when it is lower than the one of Creopse', function () {
    config(['creopse.uploads.max_size' => PHP_INT_MAX >> 10]);
    signInToMedia(PermissionList::UPLOAD_MEDIA);

    $this->getJson('/api/media-files/upload/limits')
        ->assertJsonPath('data.maxSize', (int) UploadedFile::getMaxFilesize());
});

it('keeps the limits of an upload for those who can upload', function () {
    signInToMedia(PermissionList::VIEW_MEDIA);

    $this->getJson('/api/media-files/upload/limits')->assertForbidden();
});

it('lists the images without an alternative text, and nothing else', function () {
    signInToMedia(PermissionList::VIEW_MEDIA);
    $add = fn (string $name, int $type, ?string $alt = null) => libraryFile($name)->update(['type' => $type, 'alt' => $alt]);
    $add('bare.png', 2);
    $add('emptied.png', 2, '{"en":"","fr":" "}');
    $add('told.png', 2, '{"en":"A loaf"}');
    $add('terms.pdf', 1);

    $names = fn (string $filter) => collect($this->getJson("/api/media-files?pageSize=10&{$filter}")->assertOk()->json('data.mediaFiles'))->pluck('name')->sort()->values()->all();

    expect($names('withoutAlt=1'))->toBe(['bare.png', 'emptied.png'])
        ->and($names('withoutAlt=1&query=bare'))->toBe(['bare.png'])
        ->and($names('withoutAlt=0'))->toHaveCount(4);
});
