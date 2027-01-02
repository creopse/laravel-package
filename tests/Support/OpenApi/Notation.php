<?php

namespace Creopse\Creopse\Tests\Support\OpenApi;

use InvalidArgumentException;

/**
 * Turns the short notation of the `openapi` folder into JSON Schema
 */
class Notation
{
    private const TYPES = [
        'int' => ['type' => 'integer'],
        'number' => ['type' => 'number'],
        'string' => ['type' => 'string'],
        'bool' => ['type' => 'boolean'],
        'date' => ['type' => 'string', 'format' => 'date'],
        'datetime' => ['type' => 'string', 'format' => 'date-time'],
        'date-time-text' => ['type' => 'string', 'description' => '`YYYY-MM-DD HH:MM:SS`'],
        'text' => ['$ref' => '#/components/schemas/Text'],
        'file' => ['type' => 'string', 'format' => 'binary'],
        'json' => ['type' => ['object', 'array'], 'additionalProperties' => true, 'items' => []],
        'any' => [],
    ];

    /**
     * @param  string|array<int|string, mixed>  $notation
     * @return array<string, mixed>
     */
    public static function schema(string|array $notation): array
    {
        if (is_array($notation)) {
            return array_is_list($notation)
                ? ['type' => 'array', 'items' => self::schema($notation[0])]
                : self::object($notation);
        }

        [$type, $description] = [...explode(' # ', $notation, 2), null];
        $schema = self::type($type);

        if ($description === null) {
            return $schema;
        }

        return [...$schema, 'description' => isset($schema['description']) ? "{$schema['description']}. $description" : $description];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function object(array $fields): array
    {
        $properties = [];
        $required = [];
        $parent = $fields['...'] ?? null;
        $isOpen = isset($fields['*']);

        foreach (array_diff_key($fields, ['...' => 1, '*' => 1]) as $key => $notation) {
            $name = rtrim($key, '?');
            $properties[$name] = self::schema($notation);

            if ($name === $key) {
                $required[] = $name;
            }
        }

        $schema = array_filter([
            'type' => 'object',
            'description' => $fields['*'] ?? null,
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => $isOpen ?: null,
        ]);

        return $parent ? ['allOf' => [['$ref' => "#/components/schemas/$parent"], $schema]] : $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function type(string $type): array
    {
        if (preg_match('/^(.+)\?$/', $type, $matches) && ! self::isUnion($type)) {
            return self::nullable(self::type($matches[1]));
        }

        if (isset(self::TYPES[$type])) {
            return self::TYPES[$type];
        }

        if (preg_match('/^enum\((.+)\)$/', $type, $matches)) {
            return ['type' => 'string', 'enum' => explode('|', $matches[1])];
        }

        if (preg_match('/^list\((\w+):(.+)\)$/', $type, $matches)) {
            $items = ['type' => 'array', 'items' => self::type($matches[2])];

            return ['oneOf' => [$items, [
                'type' => 'object',
                'description' => 'With `pageSize`',
                'properties' => [$matches[1] => $items, 'meta' => ['$ref' => '#/components/schemas/Meta']],
                'required' => [$matches[1], 'meta'],
            ]]];
        }

        if (preg_match('/^\[(.+)\]$/', $type, $matches)) {
            return ['type' => 'array', 'items' => self::type($matches[1])];
        }

        if (self::isUnion($type)) {
            return ['anyOf' => array_map(self::type(...), explode('|', $type))];
        }

        if (preg_match('/^@(\w+)$/', $type, $matches)) {
            return ['$ref' => "#/components/schemas/$matches[1]"];
        }

        if (preg_match('/^\{(.+)\}$/', $type, $matches)) {
            $fields = [];

            foreach (explode(',', $matches[1]) as $field) {
                [$key, $notation] = explode(':', $field);
                $fields[$key] = $notation;
            }

            return self::object($fields);
        }

        throw new InvalidArgumentException("Unknown type: $type");
    }

    private static function isUnion(string $type): bool
    {
        return str_contains($type, '|') && ! preg_match('/^(enum\(|list\(|\[)/', $type);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function nullable(array $schema): array
    {
        if (isset($schema['enum'])) {
            $schema['enum'][] = null;
        }

        return isset($schema['type'])
            ? [...$schema, 'type' => [...(array) $schema['type'], 'null']]
            : ['anyOf' => [$schema, ['type' => 'null']]];
    }
}
