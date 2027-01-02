<?php

use Creopse\Creopse\Tests\Support\OpenApi\Document;

// The answers are checked too, but by tests/TestCase.php, for every call of
// the whole suite. See openapi/README.md.

if (getenv('UPDATE_OPENAPI')) {
    it('writes the description', function () {
        expect(file_put_contents(Document::FILE, Document::json()))->toBeGreaterThan(0);
    });

    return;
}

it('describes each route of the API, and nothing else', function () {
    $routes = array_keys(Document::routes());
    $described = array_keys(Document::operations());

    expect(array_values(array_diff($routes, $described)))->toBe([])
        ->and(array_values(array_diff($described, $routes)))->toBe([]);
});

it('has an up-to-date file', function () {
    $isSame = file_get_contents(Document::FILE) === Document::json();

    expect($isSame)->toBeTrue('Run `composer openapi` to write openapi/openapi.json again');
});

it('only refers to schemas that exist, and uses them all', function () {
    preg_match_all('~"#/components/schemas/(\w+)"~', file_get_contents(Document::FILE), $matches);
    $used = array_unique($matches[1]);
    $schemas = array_keys(Document::read()['components']['schemas']);

    expect(array_values(array_diff($used, $schemas)))->toBe([])
        ->and(array_values(array_diff($schemas, $used)))->toBe([]);
});

it('gives each operation its own id, and real statuses', function () {
    $operations = collect(Document::read()['paths'])->flatMap(fn (array $operations) => array_values($operations));

    expect($operations->pluck('operationId')->duplicates()->all())->toBe([])
        ->and($operations->flatMap(fn (array $operation) => array_keys($operation['responses']))->min())->toBe(200);
});
