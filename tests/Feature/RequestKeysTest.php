<?php

use Creopse\Creopse\Http\Middleware\ConvertRequestToSnakeCase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

class ReadFiles
{
    public function handle(Request $request, Closure $next)
    {
        return $request->allFiles() ? $next($request) : abort(400);
    }
}

it('renames the keys of a request, and keeps its files apart from its values', function () {
    // The files are read before their names change
    Route::aliasMiddleware('read-files', ReadFiles::class);
    Route::post('/keys', function (Request $request) {
        $request->validate(['cover_image' => 'required|file', 'gallery.*' => 'file', 'full_name' => 'required']);

        return [
            'values' => $request->input(),
            'cover' => $request->file('cover_image')->getClientOriginalName(),
            'gallery' => count($request->file('gallery')),
            'former' => $request->hasFile('coverImage'),
        ];
    })->middleware(['read-files', ConvertRequestToSnakeCase::class]);

    $this->post('/keys?perPage=5', [
        'fullName' => 'Awa',
        'someThing' => ['innerKey' => 1],
        'coverImage' => UploadedFile::fake()->create('cover.txt', 1),
        'gallery' => [UploadedFile::fake()->create('a.txt', 1), UploadedFile::fake()->create('b.txt', 1)],
    ])->assertOk()
        ->assertJsonPath('values.full_name', 'Awa')
        ->assertJsonPath('values.some_thing.inner_key', 1)
        ->assertJsonPath('values.per_page', '5')
        ->assertJsonMissingPath('values.cover_image')
        ->assertJsonPath('cover', 'cover.txt')
        ->assertJsonPath('gallery', 2)
        ->assertJsonPath('former', false);
});
