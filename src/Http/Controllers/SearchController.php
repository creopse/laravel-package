<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Services\GlobalSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    /**
     * Find a content by its name, among those the user can read.
     */
    public function __invoke(Request $request, GlobalSearch $search)
    {
        $query = $request->query('query');

        return $this->sendResponse($search->for(
            $request->user() ?? abort(ResponseStatusCode::UNAUTHORIZED->value),
            is_string($query) ? Str::limit($query, 100, '') : '',
        ));
    }
}
