# The OpenAPI description

`openapi.json` describes the HTTP API of the package, for the developers of sites and applications. It is **generated**: do not edit it.

| File | What it holds |
| --- | --- |
| `operations/*.php` | Each operation: summary, parameters, body, answer, errors |
| `schemas.php` | The objects that several answers share |
| `description.md` | The introduction |

The addresses, their parameters, the sign-in and the permissions come from the routes.

## After a change of the API

1. Change the operation or the schema.
2. Run `composer openapi`, and commit `openapi.json` with the rest.

The tests fail when a route is not described, when `openapi.json` is not up to date, and when **any answer received during the suite** differs from its description: a field too many, a missing one, another type, an unexpected status (`tests/Support/OpenApi/ResponseCheck.php`). `tests/Feature/ApiAnswersTest.php` calls the routes that no other test calls. The bodies of the requests are not compared: the tests send wrong ones on purpose.

## Notation

```php
'PUT /pages/{page}' => [
    'Summary',
    'Description, if the summary is not enough',
    'query' => ['pageSize' => 'int'],
    'body' => ['title' => 'text', 'position?' => 'int # What it is for'],
    'status' => 200,
    'returns' => '@Page',
    'errors' => [409 => '`content/changed`: …'],
],
```

- `key?`: the field can be missing. `type?`: the value can be null. `returns?`: the answer can be empty.
- `int`, `number`, `string`, `bool`, `date`, `datetime`, `file`, `json` (an object or a list), `any`.
- `text`: a text that can hold one value by language. `date-time-text`: `YYYY-MM-DD HH:MM:SS`.
- `[int]`, `@Schema`, `enum(a|b)`, `@A|@B`.
- `list(items:@Page)`: a plain list, or a page of it with `pageSize`.
- `'...' => 'Schema'` adds the fields of another schema, and `'*' => 'Why'` allows other fields.
