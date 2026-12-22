<?php

namespace Creopse\Creopse\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

trait ReadsQueryParameters
{
    /**
     * Read a camelCase query parameter.
     *
     * ConvertRequestToSnakeCase renames the query keys of a plain GET
     * request, but leaves them as sent when the request is JSON or the
     * route does not use the middleware. Both names have to be read.
     */
    protected function queryParameter(Request $request, string $name, mixed $default = null): mixed
    {
        return $request->query($name) ?? $request->query(Str::snake($name)) ?? $default;
    }

    /**
     * Read the requested page size, null when it is missing or invalid.
     */
    protected function pageSize(Request $request): ?int
    {
        $pageSize = $this->queryParameter($request, 'pageSize');

        return is_numeric($pageSize) && (int) $pageSize > 0 ? (int) $pageSize : null;
    }

    /**
     * Apply the requested order. A name that is not in the list is ignored,
     * so that no other column can be read or guessed through the order.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, list<string>>  $sortable  Columns of each accepted name
     * @return Builder<TModel>
     */
    protected function applySort(Builder $query, Request $request, array $sortable): Builder
    {
        $sortBy = $this->queryParameter($request, 'sortBy');
        $direction = $this->queryParameter($request, 'sortDirection') === 'desc' ? 'desc' : 'asc';

        foreach (is_string($sortBy) ? $sortable[$sortBy] ?? [] : [] as $column) {
            $query->orderBy($column, $direction);
        }

        return $query;
    }
}
