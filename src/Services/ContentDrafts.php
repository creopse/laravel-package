<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\ContentDraft;
use Creopse\Creopse\Models\PageSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the changes of a content that are not published yet. The site never
 * reads them.
 *
 * What a draft holds is only known to the form that made it. Publishing it is
 * the usual change of the content, sent by that form.
 */
class ContentDrafts
{
    public function find(string $type, int|string $key): ?ContentDraft
    {
        return ContentDraft::with('user')->where('type', $type)->where('key', (string) $key)->first();
    }

    /**
     * Without what they hold. Those of the sections come with those of the pages.
     *
     * @return Collection<int, ContentDraft>
     */
    public function all(string $type): Collection
    {
        return ContentDraft::with('user')
            ->select(['id', 'type', 'key', 'user_id', 'revision', 'updated_at'])
            ->whereIn('type', $type === ContentHistory::PAGE ? [$type, ContentHistory::SECTION] : [$type])
            ->get();
    }

    /**
     * Save several drafts, or none when someone else saved one of them since it
     * was opened.
     *
     * @param  array<int, array{type: string, key: string, state: string, base_updated_at?: string|null, revision?: int|null}>  $drafts
     * @return Collection<int, ContentDraft>|ContentDraft the saved drafts, or the one that has changed
     */
    public function save(array $drafts, ?int $userId, bool $overwrite = false): Collection|ContentDraft
    {
        return DB::transaction(function () use ($drafts, $userId, $overwrite) {
            $existing = [];

            foreach ($drafts as $index => $draft) {
                $current = ContentDraft::where('type', $draft['type'])->where('key', $draft['key'])->lockForUpdate()->first();

                // A draft published or deleted meanwhile leaves nothing to overwrite
                if ($current && ! $overwrite && $current->revision !== (int) ($draft['revision'] ?? 0)) {
                    return $current;
                }

                $existing[$index] = $current;
            }

            $saved = new Collection;

            foreach ($drafts as $index => $draft) {
                $record = $existing[$index] ?? new ContentDraft(['type' => $draft['type'], 'key' => $draft['key'], 'revision' => 0]);

                $record->fill([
                    'state' => $draft['state'],
                    'base_updated_at' => $draft['base_updated_at'] ?? null,
                    // From the time, so that a draft started again after a
                    // publication is not taken for the previous one
                    'revision' => max($record->revision + 1, now()->getTimestamp()),
                    'user_id' => $userId,
                ])->save();

                $saved->push($record->load('user'));
            }

            return $saved;
        });
    }

    /**
     * Forget a draft once published. One saved by someone else since stays.
     */
    public function published(string $type, int|string $key, int $revision): void
    {
        ContentDraft::where('type', $type)->where('key', (string) $key)->where('revision', '<=', $revision)->delete();
    }

    public function forget(string $type, int|string $key): void
    {
        ContentDraft::where('type', $type)->where('key', (string) $key)->delete();

        if ($type === ContentHistory::PAGE) {
            ContentDraft::where('type', ContentHistory::SECTION)->where('key', 'like', "{$key}:%")->delete();
        }
    }

    /**
     * Forget the drafts of the sections that are no longer on the page.
     */
    public function forgetRemovedSections(int|string $pageId): void
    {
        $keys = PageSection::where('page_id', $pageId)->get()->map(fn (PageSection $section) => ContentHistory::sectionKey(
            $pageId,
            $section->getAttribute('section_id'),
            $section->getAttribute('link_id'),
        ));

        ContentDraft::where('type', ContentHistory::SECTION)
            ->where('key', 'like', "{$pageId}:%")
            ->whereNotIn('key', $keys)
            ->delete();
    }
}
