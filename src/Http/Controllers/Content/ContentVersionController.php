<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\ContentVersion;
use Creopse\Creopse\Services\ContentDiff;
use Creopse\Creopse\Services\ContentHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ContentVersionController extends Controller
{
    public function __construct(
        private readonly ContentHistory $history,
        private readonly ContentDiff $diff,
    ) {
        //
    }

    /**
     * The versions of a content, the last one first, with what each changed.
     */
    public function index(Request $request, string $type, string $key)
    {
        $subject = $this->subject($request, $type, $key);
        $current = $this->history->state($type, $subject);
        $versions = $this->history->versions($type, $key);
        $currentId = $versions->first(fn (ContentVersion $version) => $this->history->same($version->state, $current))?->id;

        return $this->sendResponse($versions->values()->map(function (ContentVersion $version, int $index) use ($versions, $subject, $currentId) {
            $previous = $versions->values()->get($index + 1);

            return [
                'id' => $version->id,
                'createdAt' => $version->created_at,
                'restoredFrom' => $version->restored_from,
                'user' => $version->user?->fullname,
                'isCurrent' => $version->id === $currentId,
                'changes' => $previous
                    ? collect($this->diff->between($subject, $previous->state, $version->state))
                        ->map(fn (array $change) => ['field' => $change['field'], 'labels' => $change['labels']])
                        ->unique()
                        ->values()
                    : [],
            ];
        }));
    }

    /**
     * What putting the version back would change.
     */
    public function show(Request $request, string $type, string $key, int $version)
    {
        $subject = $this->subject($request, $type, $key);

        return $this->sendResponse($this->diff->between(
            $subject,
            $this->history->state($type, $subject),
            $this->version($type, $key, $version)->state
        ));
    }

    public function restore(Request $request, string $type, string $key, int $version)
    {
        $this->subject($request, $type, $key);
        $this->history->restore($this->version($type, $key, $version));

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Version restored successfully');
    }

    private function subject(Request $request, string $type, string $key): Model
    {
        $permission = $type === ContentHistory::ARTICLE ? PermissionList::MANAGE_NEWS : PermissionList::MANAGE_CONTENT;

        abort_unless((bool) $request->user()?->can($permission->value), ResponseStatusCode::FORBIDDEN->value);

        return $this->history->find($type, $key) ?? abort(ResponseStatusCode::NOT_FOUND->value);
    }

    private function version(string $type, string $key, int $id): ContentVersion
    {
        return ContentVersion::where('type', $type)->where('key', $key)->findOrFail($id);
    }
}
