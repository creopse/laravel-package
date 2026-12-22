<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Services\ContentDrafts;
use Creopse\Creopse\Services\ContentHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

trait ProtectsContent
{
    private function history(): ContentHistory
    {
        return app(ContentHistory::class);
    }

    /**
     * Forget the draft that has just been published. The caller sends its
     * revision as `draft_revision`; without it, the draft stays.
     */
    private function forgetPublishedDraft(Request $request, string $type, int|string $key): void
    {
        if ($request->filled('draft_revision')) {
            app(ContentDrafts::class)->published($type, $key, $request->integer('draft_revision'));
        }
    }

    /**
     * Refuse a change made from an older state of the content than the current
     * one: it would erase, unseen, what someone else has just saved.
     *
     * The caller sends the `updated_at` it started from as `base_updated_at`.
     * Without it, nothing is checked.
     */
    private function refuseIfChanged(Request $request, string $type, int|string $key): ?JsonResponse
    {
        $base = $request->input('base_updated_at');
        $current = $base ? $this->history()->find($type, $key)?->getAttribute('updated_at') : null;

        if (! $current) {
            return null;
        }

        try {
            if (Carbon::parse($base)->equalTo($current)) {
                return null;
            }
        } catch (Throwable) {
            // Not a date: the caller cannot tell what it started from
        }

        return $this->sendResponse(
            [
                'updatedAt' => $current,
                'user' => $this->history()->versions($type, $key)->first()?->user?->fullname,
            ],
            ResponseStatusCode::CONFLICT,
            'The content has changed since it was opened',
            ResponseErrorCode::CONTENT_CHANGED
        );
    }
}
