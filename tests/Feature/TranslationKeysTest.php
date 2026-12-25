<?php

use Illuminate\Support\Facades\File;

it('gives the texts of the site under their own keys', function () {
    $file = lang_path('xx.json');
    File::ensureDirectoryExists(lang_path());
    File::put($file, json_encode(['Page Not Found!' => 'Page introuvable !', 'my_key' => 'Ma clé']));

    try {
        $this->getJson('/api/translations/xx')
            ->assertOk()
            ->assertExactJson(['data' => ['translation' => [
                'Page Not Found!' => 'Page introuvable !',
                'my_key' => 'Ma clé',
            ]]]);
    } finally {
        File::delete($file);
    }
});
