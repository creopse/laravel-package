<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Services\ContentHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait FindsVersionedContent
{
    /**
     * Refuse those who cannot edit this type of content.
     */
    private function authorizeType(Request $request, string $type): void
    {
        $permission = $type === ContentHistory::ARTICLE ? PermissionList::MANAGE_NEWS : PermissionList::MANAGE_CONTENT;

        abort_unless((bool) $request->user()?->can($permission->value), ResponseStatusCode::FORBIDDEN->value);
    }

    private function subject(Request $request, string $type, string $key): Model
    {
        $this->authorizeType($request, $type);

        return app(ContentHistory::class)->find($type, $key) ?? abort(ResponseStatusCode::NOT_FOUND->value);
    }
}
