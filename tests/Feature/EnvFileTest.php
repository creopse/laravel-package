<?php

use Creopse\Creopse\Helpers\EnvFile;
use Dotenv\Dotenv;

beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/creopse-env-'.uniqid();
    mkdir($this->folder);
    app()->useEnvironmentPath($this->folder);
});

afterEach(function () {
    array_map(unlink(...), glob($this->folder.'/{,.}[!.]*', GLOB_BRACE));
    rmdir($this->folder);
});

it('writes a value that can be read back as it is', function (string $value) {
    file_put_contents(EnvFile::path(), "APP_NAME=Test\nDB_PASSWORD=old\n# a comment\nLAST=1\n");

    EnvFile::set(['DB_PASSWORD' => $value]);

    $content = file_get_contents(EnvFile::path());
    expect(Dotenv::parse($content))->toMatchArray(['DB_PASSWORD' => $value, 'APP_NAME' => 'Test', 'LAST' => '1'])
        ->and($content)->toContain('# a comment');
})->with(['pa$1ss', 'a b\\c', 'q"x\\', "it's", '${APP_NAME}', 'x\\1y', '#sharp', 'é à', 'a=b', '', ' space ']);

it('adds the values that are missing', function () {
    file_put_contents(EnvFile::path(), 'APP_NAME=Test');

    EnvFile::set(['SESSION_SECURE_COOKIE' => false, 'DB_PORT' => 3306, 'SESSION_DOMAIN' => null]);

    expect(Dotenv::parse(file_get_contents(EnvFile::path())))
        ->toBe(['APP_NAME' => 'Test', 'SESSION_SECURE_COOKIE' => 'false', 'DB_PORT' => '3306', 'SESSION_DOMAIN' => '']);
});

it('starts from the example of the project when there is no file', function () {
    file_put_contents($this->folder.'/.env.example', "APP_NAME=Example\n");

    EnvFile::set(['DB_PORT' => 1]);

    expect(Dotenv::parse(file_get_contents(EnvFile::path())))->toBe(['APP_NAME' => 'Example', 'DB_PORT' => '1']);
});
