<?php

namespace Creopse\Creopse\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

trait ListsMonths
{
    /**
     * The months in which records were created, as "2026-12", latest first.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Collection<int, string>
     */
    protected function monthsOf(Builder $query): Collection
    {
        $month = match (DB::connection($query->getModel()->getConnectionName())->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', created_at)",
            'pgsql' => "to_char(created_at, 'YYYY-MM')",
            'sqlsrv' => "format(created_at, 'yyyy-MM')",
            default => "DATE_FORMAT(created_at, '%Y-%m')",
        };

        return $query->toBase()
            ->selectRaw("{$month} as month")
            ->whereNotNull('created_at')
            ->groupByRaw($month)
            ->orderByRaw("{$month} desc")
            ->pluck('month');
    }
}
