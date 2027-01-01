<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Models\MissingPage;
use Creopse\Creopse\Services\Redirects;
use Illuminate\Http\Request;

class MissingPageController extends Controller
{
    public function index(Redirects $redirects)
    {
        $pages = MissingPage::orderByDesc('hits')->orderByDesc('last_seen_at')->get();

        // Those that were created since
        return $this->sendResponse($pages->reject(fn (MissingPage $page) => $redirects->pageExists($page->path))->values());
    }

    public function update(Request $request, MissingPage $missingPage)
    {
        $request->validate(['is_ignored' => ['required', 'boolean']]);

        $missingPage->update(['is_ignored' => $request->boolean('is_ignored')]);

        return $this->sendResponse($missingPage);
    }

    public function destroy(MissingPage $missingPage)
    {
        $missingPage->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Missing page deleted successfully');
    }

    /**
     * Start the list again, such as after the launch of a new site. What was
     * ignored stays so.
     */
    public function clear()
    {
        MissingPage::where('is_ignored', false)->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Missing pages deleted successfully');
    }
}
