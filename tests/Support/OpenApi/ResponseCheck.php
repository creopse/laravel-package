<?php

namespace Creopse\Creopse\Tests\Support\OpenApi;

use Illuminate\Foundation\Http\Events\RequestHandled;
use PHPUnit\Framework\Assert;
use stdClass;

/**
 * Compares the answers of the API to its description. A field that is not
 * described is an error, as well as a described one that is missing.
 */
class ResponseCheck
{
    public static function handle(RequestHandled $event): void
    {
        $route = $event->request->route();
        $path = $route && str_starts_with($route->uri(), 'api/') ? str_replace('?}', '}', Document::path($route)) : null;
        $method = strtolower($event->request->method());
        $operation = Document::read()['paths'][$path][$method === 'patch' ? 'put' : $method] ?? null;
        $status = $event->response->getStatusCode();

        // The routes that a test adds are not described
        if ($operation === null || $status === 500) {
            return;
        }

        $response = $operation['responses'][$status] ?? null;
        $name = strtoupper($method)." $path ($status)";

        Assert::assertNotNull($response, "$name: this status is not in openapi/operations");

        $schema = self::resolve($response)['content']['application/json']['schema'] ?? null;

        if ($schema) {
            $content = $event->response->getContent();

            if ($event->response->headers->get('Content-Encoding') === 'gzip') {
                $content = gzdecode($content);
            }

            // PHP writes an empty answer as a list
            $answer = json_decode($content) ?: new stdClass;
            $errors = self::errors($answer, $schema, '');

            Assert::assertSame([], $errors, "$name: the answer differs from the description in the openapi folder");
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<int, string>
     */
    public static function errors(mixed $value, array $schema, string $at): array
    {
        $schema = self::resolve($schema);

        foreach (['anyOf', 'oneOf'] as $key) {
            if (isset($schema[$key])) {
                // The choices of the same type first: their errors say more
                $tries = array_map(fn (array $choice) => self::errors($value, $choice, $at), $schema[$key]);
                usort($tries, fn (array $a, array $b) => [str_starts_with($a[0] ?? '', "$at: "), count($a)] <=> [str_starts_with($b[0] ?? '', "$at: "), count($b)]);

                return $tries[0];
            }
        }

        if (isset($schema['allOf'])) {
            $schema = self::merge($schema);
        }

        $types = (array) ($schema['type'] ?? []);

        if ($types && ! array_intersect($types, self::types($value))) {
            return ["$at: ".implode(' or ', $types).' expected, '.get_debug_type($value).' found'];
        }

        if ($value !== null && isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return ["$at: \"$value\" is not in the enum"];
        }

        if (is_string($value) && ($schema['format'] ?? null) === 'date-time' && ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)$/', $value)) {
            return ["$at: \"$value\" is not a date-time"];
        }

        $errors = [];

        if (is_array($value) && isset($schema['items'])) {
            foreach ($value as $index => $item) {
                $errors = [...$errors, ...self::errors($item, $schema['items'], "{$at}[$index]")];
            }
        }

        if ($value instanceof stdClass && isset($schema['properties'])) {
            foreach (array_diff($schema['required'] ?? [], array_keys((array) $value)) as $missing) {
                $errors[] = "$at.$missing: missing";
            }

            foreach ((array) $value as $key => $item) {
                if (isset($schema['properties'][$key])) {
                    $errors = [...$errors, ...self::errors($item, $schema['properties'][$key], "$at.$key")];
                } elseif (empty($schema['additionalProperties'])) {
                    $errors[] = "$at.$key: not described";
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function resolve(array $schema): array
    {
        return isset($schema['$ref'])
            ? data_get(Document::read(), str_replace('/', '.', substr($schema['$ref'], 2)))
            : $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function merge(array $schema): array
    {
        $merged = ['type' => 'object', 'properties' => [], 'required' => []];

        foreach ($schema['allOf'] as $part) {
            $part = self::resolve($part);
            $part = isset($part['allOf']) ? self::merge($part) : $part;
            $merged['properties'] = [...$merged['properties'], ...$part['properties'] ?? []];
            $merged['required'] = [...$merged['required'], ...$part['required'] ?? []];
        }

        return $merged;
    }

    /**
     * @return array<int, string>
     */
    private static function types(mixed $value): array
    {
        return match (true) {
            $value === null => ['null'],
            is_bool($value) => ['boolean'],
            is_int($value) => ['integer', 'number'],
            is_float($value) => ['number'],
            is_string($value) => ['string'],
            is_array($value) => ['array'],
            default => ['object'],
        };
    }
}
