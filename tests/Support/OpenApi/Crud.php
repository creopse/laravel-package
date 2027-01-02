<?php

namespace Creopse\Creopse\Tests\Support\OpenApi;

/**
 * The operations that many contents have in common
 */
class Crud
{
    public const SEARCH = [
        'pageSize' => 'int # Without it, the answer is a plain list',
        'page' => 'int',
        'query' => 'string # Search',
    ];

    public const IDS = ['ids' => '[int]'];

    public const ORDER = ['items' => [['id' => 'int', '*' => 'The contents, in the order wanted. Only `id` is read']]];

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $onUpdate  What a change must still send
     * @return array<string, array<int|string, mixed>>
     */
    public static function of(string $path, string $name, string $schema, array $body, array $onUpdate = [], bool $isPaged = true): array
    {
        $list = preg_replace('#/\{\w+\}$#', '', $path);
        $plural = self::plural($name);

        return [
            "GET $list" => ["The {$plural}", ...($isPaged ? ['query' => self::SEARCH] : []), 'returns' => $isPaged ? "list(items:@$schema)" : "[@$schema]"],
            "GET $path" => [ucfirst(self::article($name)), 'returns' => "@$schema"],
            "POST $list" => ['Create '.self::article($name), 'body' => $body, 'status' => 201, 'returns' => "@$schema"],
            "PUT $path" => ['Change '.self::article($name), 'body' => [...array_diff_key(self::optional($body), array_combine(array_map(fn ($key) => "$key?", array_keys($onUpdate)), $onUpdate)), ...$onUpdate], 'returns' => "@$schema"],
            "DELETE $path" => ['Delete '.self::article($name)],
        ];
    }

    /**
     * For the contents that go to a trash before they are deleted
     *
     * @return array<string, array<int|string, mixed>>
     */
    public static function trash(string $path, string $parameter, string $name, string $schema): array
    {
        $list = preg_replace('#/\{\w+\}$#', '', $path);
        $one = self::article($name);

        return [
            "DELETE $path" => ["Move $one to the trash"],
            "PUT $list/restore/$parameter" => ["Take $one out of the trash", 'returns' => "@$schema"],
            "DELETE $list/force/$parameter" => ["Delete $one for good", 'errors' => [409 => 'It is not in the trash']],
        ];
    }

    /**
     * @return array<string, array<int|string, mixed>>
     */
    public static function subscribers(string $path, string $name, string $key, string $schema): array
    {
        $list = preg_replace('#/\{\w+\}$#', '', $path);

        return [
            "GET $list" => ['The subscribed '.self::plural($name), 'returns' => "[@$schema]"],
            "GET $path" => ['A subscribed '.$name, 'returns' => "@$schema"],
            "PUT $path" => ['Change a subscribed '.$name, 'body' => [$key => 'string'], 'returns' => "@$schema"],
            "DELETE $path" => ['Delete a subscribed '.$name],
            "POST $list/import" => ['Subscribe several '.self::plural($name), 'body' => ["{$key}s" => '[string]'], 'returns' => ['added' => 'int', 'ignored' => 'int # Already there, or not valid']],
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public static function optional(array $fields): array
    {
        return array_combine(array_map(fn (string $key) => rtrim($key, '?').'?', array_keys($fields)), $fields);
    }

    private static function plural(string $name): string
    {
        return preg_replace('/y$/', 'ie', $name).(str_ends_with($name, 's') ? 'es' : 's');
    }

    private static function article(string $name): string
    {
        return (preg_match('/^[aeio]/', $name) ? 'an ' : 'a ').$name;
    }
}
