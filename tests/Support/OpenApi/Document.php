<?php

namespace Creopse\Creopse\Tests\Support\OpenApi;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionNamedType;
use stdClass;

/**
 * Builds the OpenAPI description. The addresses, their parameters and the
 * access rules come from the routes, the rest from the `openapi` folder.
 */
class Document
{
    /** Only for the installation, which the admin panel handles */
    public const INTERNAL = '#^/(install|database|server)(/|$)#';

    private const FOLDER = __DIR__.'/../../../openapi';

    public const FILE = self::FOLDER.'/openapi.json';

    /**
     * @return array<string, mixed>
     */
    public static function read(): array
    {
        static $document;

        return $document ??= json_decode(file_get_contents(self::FILE), true);
    }

    public static function json(): string
    {
        $json = json_encode(self::withObjects(self::build()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Half the size with an indent of one space
        return preg_replace_callback('/^ +/m', fn (array $indent) => str_repeat(' ', intdiv(strlen($indent[0]), 4)), $json)."\n";
    }

    /**
     * JSON tells an empty object from an empty list. Only the scopes of an
     * access are an empty list here.
     */
    private static function withObjects(mixed $value, bool $isAccess = false): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if ($value === []) {
            return new stdClass;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $isAccess && is_string($key) ? $item : self::withObjects($item, $isAccess || $key === 'security');
        }

        return $value;
    }

    /**
     * The described operations, such as "GET /pages", with their group
     *
     * @return array<string, array<int|string, mixed>>
     */
    public static function operations(): array
    {
        $operations = [];

        foreach (glob(self::FOLDER.'/operations/*.php') as $file) {
            foreach (require $file as $group => $described) {
                foreach ($described as $key => $operation) {
                    $operations[$key] = [...$operation, 'group' => $group];
                }
            }
        }

        return $operations;
    }

    /**
     * The routes of the API, by "GET /pages"
     *
     * @return array<string, Route>
     */
    public static function routes(): array
    {
        $routes = [];

        foreach (Router::getRoutes() as $route) {
            $path = self::path($route);

            if ($path !== null && ! preg_match(self::INTERNAL, $path)) {
                $routes["{$route->methods()[0]} $path"] = $route;
            }
        }

        return $routes;
    }

    public static function path(Route $route): ?string
    {
        return str_starts_with($route->uri(), 'api/') ? substr($route->uri(), 3) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $operations = self::operations();
        $paths = [];

        foreach (self::routes() as $key => $route) {
            if (! isset($operations[$key])) {
                continue;
            }

            [$method, $uri] = explode(' ', $key);

            $without = '';

            // OpenAPI has no optional part in an address: one address for each form
            while (true) {
                $path = str_replace('?}', '}', $uri);

                // `/news-tags/articles` is a route of its own
                if ($without === '' || ! isset($operations["$method $path"])) {
                    $paths[$path][strtolower($method)] = self::operation($method, $path, $route, $operations[$key], $without);
                }

                if (! str_ends_with($uri, '?}')) {
                    break;
                }

                $without = ' without '.trim(Str::afterLast($uri, '/'), '{?}');
                $uri = Str::beforeLast($uri, '/');
            }
        }

        ksort($paths);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Creopse API',
                'version' => self::version(),
                'license' => ['name' => 'Proprietary', 'url' => 'https://github.com/creopse/laravel-package/blob/master/LICENSE.md'],
                'description' => trim(file_get_contents(self::FOLDER.'/description.md')),
            ],
            'servers' => [['url' => '{site}/api', 'variables' => ['site' => ['default' => 'https://example.com', 'description' => 'Address of the site']]]],
            'security' => [['token' => []], ['session' => []]],
            'tags' => array_map(fn (string $name) => ['name' => $name], array_values(array_unique(array_column($operations, 'group')))),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'token' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'For the mobile applications and the other services'],
                    'session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session', 'description' => 'For the pages of the site. The changes also need the `X-XSRF-TOKEN` header'],
                ],
                'responses' => self::errors(),
                'schemas' => [
                    'Text' => ['type' => 'string', 'description' => 'A text. On a site in several languages, it can be a JSON object with a text by language: `{"fr": "…", "en": "…"}`'],
                    'Error' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string', 'description' => 'For the developers, in English. Do not show it'],
                            'errorCode' => ['$ref' => '#/components/schemas/ErrorCode'],
                            'data' => ['description' => 'The errors by field when `errorCode` is `form/invalid_data`'],
                            'errors' => ['type' => ['object', 'array'], 'description' => 'The errors by field, for some of the operations'],
                        ],
                    ],
                    'ErrorCode' => ['type' => 'string', 'enum' => array_column(ResponseErrorCode::cases(), 'value')],
                    ...array_map(Notation::schema(...), require self::FOLDER.'/schemas.php'),
                ],
            ],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $described
     * @return array<string, mixed>
     */
    private static function operation(string $method, string $path, Route $route, array $described, string $without): array
    {
        $middleware = array_filter($route->gatherMiddleware(), 'is_string');
        $needsAccount = in_array('auth:sanctum', $middleware, true);
        $permissions = [];

        foreach ($middleware as $name) {
            if (str_starts_with($name, 'permission:')) {
                $permissions = explode('|', Str::after($name, ':'));
            }
        }

        $description = array_filter([
            $described[1] ?? null,
            $permissions ? 'Permission: '.implode(' or ', array_map(fn ($name) => "`$name`", $permissions)).'.' : null,
        ]);

        return array_filter([
            'operationId' => Str::camel(strtolower($method).' '.preg_replace('/\W+/', ' ', str_replace('{', 'by ', $path)).$without),
            'tags' => [$described['group']],
            'summary' => $described[0],
            'description' => implode("\n\n", $description),
            'security' => $needsAccount ? null : [[], ['token' => []], ['session' => []]],
            'x-permissions' => $permissions,
            'parameters' => [...self::pathParameters($path, $route), ...self::queryParameters($described['query'] ?? [])],
            'requestBody' => self::body($described),
            'responses' => self::responses($path, $described, $needsAccount),
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function pathParameters(string $path, Route $route): array
    {
        preg_match_all('/\{(\w+)\}/', $path, $matches);
        $keys = [];

        foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : null;

            if ($class) {
                $model = new $class;
                $key = $route->bindingFieldFor(Str::snake($parameter->getName())) ?? $model->getRouteKeyName();
                $keys[Str::snake($parameter->getName())] = $key === $model->getKeyName()
                    ? ['schema' => ['type' => $model->getKeyType() === 'int' ? 'integer' : 'string']]
                    : ['description' => "Its `$key`", 'schema' => ['type' => 'string']];
            }
        }

        return array_map(function (string $name) use ($route, $keys) {
            $pattern = $route->wheres[$name] ?? null;

            return ['name' => $name, 'in' => 'path', 'required' => true, ...match (true) {
                $pattern === '[0-9]+' => ['schema' => ['type' => 'integer']],
                $pattern !== null && (bool) preg_match('/^[\w-]+(\|[\w-]+)+$/', $pattern) => ['schema' => ['type' => 'string', 'enum' => explode('|', $pattern)]],
                default => $keys[Str::snake($name)] ?? ['schema' => ['type' => 'string']],
            }];
        }, $matches[1]);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<int, array<string, mixed>>
     */
    private static function queryParameters(array $query): array
    {
        $parameters = [];

        foreach ($query as $name => $notation) {
            $schema = Notation::schema($notation);
            $description = $schema['description'] ?? null;
            $isList = ($schema['type'] ?? null) === 'array';
            unset($schema['description']);

            // As PHP reads it: 1 and 0, and `tags[]=1&tags[]=2`
            $parameters[] = array_filter([
                'name' => $isList ? "{$name}[]" : $name,
                'in' => 'query',
                'description' => $description,
                'schema' => ($schema['type'] ?? null) === 'boolean' ? ['type' => 'integer', 'enum' => [0, 1]] : $schema,
            ], fn ($value) => $value !== null);
        }

        return $parameters;
    }

    /**
     * @param  array<int|string, mixed>  $described
     * @return array<string, mixed>|null
     */
    private static function body(array $described): ?array
    {
        $notation = $described['body'] ?? $described['body?'] ?? null;

        if ($notation === null) {
            return null;
        }

        $hasFile = str_contains(json_encode($notation), '"file') || str_contains(json_encode($notation), '[file]');

        return [
            'required' => isset($described['body']),
            'content' => [$hasFile ? 'multipart/form-data' : 'application/json' => ['schema' => Notation::schema($notation)]],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $described
     * @return array<int|string, mixed>
     */
    private static function responses(string $path, array $described, bool $needsAccount): array
    {
        $statuses = $described['status'] ?? 200;
        $responses = [];

        foreach (is_array($statuses) ? $statuses : [$statuses => 'Done'] as $status => $text) {
            $responses[$status] = ['description' => $text, 'content' => self::content($described)];
        }

        $errors = array_filter([
            401 => $needsAccount,
            403 => $needsAccount,
            404 => str_contains($path, '{'),
            422 => isset($described['body']) || isset($described['body?']),
            429 => true,
        ]);

        foreach ($errors as $status => $_) {
            $responses[$status] = ['$ref' => '#/components/responses/'.$status];
        }

        foreach ($described['errors'] ?? [] as $status => $text) {
            $responses[$status] = ['description' => $text, 'content' => self::errorContent()];
        }

        ksort($responses);

        return $responses;
    }

    /**
     * @param  array<int|string, mixed>  $described
     * @return array<string, mixed>
     */
    private static function content(array $described): array
    {
        $returns = $described['returns'] ?? $described['returns?'] ?? null;

        if ($returns === 'file') {
            return ['application/octet-stream' => ['schema' => Notation::schema('file')]];
        }

        return ['application/json' => ['schema' => array_filter([
            'type' => 'object',
            'properties' => [
                ...($returns === null ? [] : ['data' => Notation::schema($returns)]),
                'message' => ['type' => 'string'],
            ],
            'required' => isset($described['returns']) ? ['data'] : null,
        ])]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function errors(): array
    {
        return array_map(fn (string $text) => ['description' => $text, 'content' => self::errorContent()], [
            401 => 'Not signed in',
            403 => 'The account does not have the right, or is disabled',
            404 => 'Not found',
            422 => 'Invalid data, with the errors by field',
            429 => 'Too many calls: wait for the number of seconds of the `Retry-After` header',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function errorContent(): array
    {
        return ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]];
    }

    private static function version(): string
    {
        preg_match('/^## \[?v?(\d+\.\d+\.\d+)/m', file_get_contents(self::FOLDER.'/../CHANGELOG.md'), $matches);

        return $matches[1] ?? '0.0.0';
    }
}
