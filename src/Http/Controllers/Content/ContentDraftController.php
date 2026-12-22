<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Services\ContentDrafts;
use Creopse\Creopse\Services\ContentHistory;
use Creopse\Creopse\Traits\FindsVersionedContent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContentDraftController extends Controller
{
    use FindsVersionedContent;

    public function __construct(private readonly ContentDrafts $drafts)
    {
        //
    }

    /**
     * Which contents have changes that are not published.
     */
    public function index(Request $request, string $type)
    {
        $this->authorizeType($request, $type);

        return $this->sendResponse($this->drafts->all($type)->map(fn (ContentDraft $draft) => $this->describe($draft))->values());
    }

    /**
     * The draft of a content, or nothing.
     */
    public function show(Request $request, string $type, string $key)
    {
        $this->subject($request, $type, $key);
        $draft = $this->drafts->find($type, $key);

        return $this->sendResponse($draft ? [
            ...$this->describe($draft),
            'state' => $draft->state,
            'baseUpdatedAt' => $draft->base_updated_at,
        ] : null);
    }

    /**
     * Save the drafts of one or several contents, all or none.
     */
    public function save(Request $request)
    {
        // The state is a text: its keys must come back as they were sent
        $drafts = $request->validate([
            'drafts' => ['required', 'array', 'max:200'],
            'drafts.*.type' => ['required', Rule::in(ContentHistory::TYPES)],
            'drafts.*.key' => ['required', 'string', 'max:255'],
            'drafts.*.state' => ['required', 'json'],
            'drafts.*.base_updated_at' => ['nullable', 'date'],
            'drafts.*.revision' => ['nullable', 'integer'],
        ])['drafts'];

        foreach ($drafts as $draft) {
            $this->subject($request, $draft['type'], $draft['key']);
        }

        $saved = $this->drafts->save($drafts, $request->user()?->id, $request->boolean('overwrite'));

        if ($saved instanceof ContentDraft) {
            return $this->sendResponse(
                ['updatedAt' => $saved->updated_at, 'user' => $saved->user?->fullname],
                ResponseStatusCode::CONFLICT,
                'The draft has changed since it was opened',
                ResponseErrorCode::DRAFT_CHANGED
            );
        }

        return $this->sendResponse(
            $saved->map(fn (ContentDraft $draft) => $this->describe($draft))->values(),
            ResponseStatusCode::OK,
            'Draft saved successfully'
        );
    }

    public function destroy(Request $request, string $type, string $key)
    {
        $this->subject($request, $type, $key);
        ContentDraft::where('type', $type)->where('key', $key)->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Draft deleted successfully');
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(ContentDraft $draft): array
    {
        return [
            'type' => $draft->type,
            'key' => $draft->key,
            'revision' => $draft->revision,
            'updatedAt' => $draft->updated_at,
            'user' => $draft->user?->fullname,
        ];
    }
}
