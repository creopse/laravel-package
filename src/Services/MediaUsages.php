<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Events\Content\ContentEvent;
use Creopse\Creopse\Events\Content\ContentUpdatedEvent;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Finds the contents that show a file of the media library.
 *
 * They hold the path of the file, alone in a column or inside a JSON or a text.
 * What the plugins keep in tables of their own is not known here.
 */
class MediaUsages
{
    // More would not be read
    private const LISTED = 50;

    private const SOURCES = [
        'page' => ['pages', ['seo', 'content']],
        'section' => ['page_section', ['data', 'settings']],
        'article' => ['news_articles', ['featured_image', 'summary', 'content']],
        'item' => ['content_model_items', ['content_model_data']],
        'contentModel' => ['content_models', ['image']],
        'category' => ['news_categories', ['image', 'description']],
        'menu' => ['menus', ['data']],
        'menuItem' => ['menu_items', ['image', 'icon']],
        'ad' => ['ads', ['content', 'data']],
        'video' => ['video_items', ['path', 'thumbnail', 'user_metadata']],
        'videoCategory' => ['video_categories', ['image']],
        'campaign' => ['newsletter_campaigns', ['content', 'raw_content']],
        'information' => ['app_information', ['value']],
        'setting' => ['app_settings', ['value']],
        'user' => ['users', ['avatar']],
    ];

    private const CONTENT = [PermissionList::VIEW_CONTENT, PermissionList::MANAGE_CONTENT, PermissionList::USE_VISUAL_EDITOR];

    private const NEWS = [PermissionList::MANAGE_NEWS, PermissionList::CREATE_ARTICLE, PermissionList::EDIT_ARTICLE, PermissionList::DELETE_ARTICLE];

    /**
     * Those the user cannot read are only counted.
     *
     * @return array{usages: list<array<string, mixed>>, total: int, hidden: int}
     */
    public function for(Authorizable $user, string $path): array
    {
        [$shown, $hidden] = collect($this->find($path))
            ->partition(fn (array $usage) => collect($this->readers($usage['type']))
                ->contains(fn (PermissionList $permission) => $user->can($permission->value)));

        return [
            'usages' => array_values($shown->take(self::LISTED)->all()),
            'total' => $shown->count(),
            'hidden' => $hidden->count(),
        ];
    }

    /**
     * Make the contents show another file, their drafts and their history
     * included: a version put back must not bring a missing file.
     */
    public function move(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        DB::transaction(function () use ($from, $to) {
            $events = [];

            foreach (self::SOURCES as $type => [$table, $columns]) {
                foreach ($this->rows($table, $columns, $from) as $row) {
                    // Someone who has the content open must be told before the
                    // old file is saved again
                    $this->rewrite($table, $columns, $row, $from, $to, ['updated_at' => now()]);

                    $event = match ($type) {
                        'page' => [ContentEvent::PAGE, $row->id],
                        'section' => [ContentEvent::PAGE, $row->page_id],
                        'article' => [ContentEvent::ARTICLE, $row->id],
                        'item' => [ContentEvent::ITEM, $row->id],
                        default => null,
                    };

                    if ($event) {
                        $events["{$event[0]}:{$event[1]}"] = $event;
                    }
                }
            }

            foreach (['content_drafts', 'content_versions'] as $table) {
                foreach ($this->rows($table, ['state'], $from) as $row) {
                    $this->rewrite($table, ['state'], $row, $from, $to);
                }
            }

            DB::afterCommit(function () use ($events) {
                foreach ($events as [$type, $id]) {
                    Event::dispatch(new ContentUpdatedEvent($type, (int) $id));
                }
            });
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function find(string $path): array
    {
        $usages = [];

        foreach (self::SOURCES as $type => [$table, $columns]) {
            foreach ($this->rows($table, $columns, $path) as $row) {
                // In the trash, it is on no page
                if (($row->deleted_at ?? null) === null) {
                    $usages[$this->keyOf($type, $row)] = [$type, $row, false];
                }
            }
        }

        foreach ($this->rows('content_drafts', ['state'], $path) as $draft) {
            $row = isset(self::SOURCES[$draft->type]) ? $this->rowOf($draft->type, $draft->key) : null;

            if ($row && ($row->deleted_at ?? null) === null) {
                $usages[$this->keyOf($draft->type, $row)] ??= [$draft->type, $row, true];
            }
        }

        return $this->describe(array_values($usages));
    }

    /**
     * @param  list<array{string, \stdClass, bool}>  $usages
     * @return list<array<string, mixed>>
     */
    private function describe(array $usages): array
    {
        $ids = ['page_id' => [], 'section_id' => [], 'content_model_id' => []];

        foreach ($usages as [$type, $row]) {
            if ($type === 'section') {
                $ids['page_id'][] = $row->page_id;
                $ids['section_id'][] = $row->section_id;
            } elseif ($type === 'item') {
                $ids['content_model_id'][] = $row->content_model_id;
            }
        }

        $pages = DB::table('pages')->whereIn('id', $ids['page_id'])->get(['id', 'title', 'slug'])->keyBy('id');
        $sections = DB::table('sections')->whereIn('id', $ids['section_id'])->pluck('title', 'id');
        $models = DB::table('content_models')->whereIn('id', $ids['content_model_id'])->get(['id', 'title', 'title_field_name'])->keyBy('id');

        $described = [];

        foreach ($usages as [$type, $row, $isDraft]) {
            $details = match ($type) {
                'page' => ['title' => $row->title, 'slug' => $row->slug],
                'section' => [
                    'title' => $row->link_title ?: $sections->get($row->section_id),
                    'parent' => $pages->get($row->page_id)?->title,
                    'slug' => $pages->get($row->page_id)?->slug,
                ],
                // The panel names an item from its fields, as in the lists
                'item' => [
                    'title' => $row->title,
                    'contentModelData' => ['index' => (object) $this->shortTexts($row)],
                    'contentModel' => [
                        'id' => $row->content_model_id,
                        'title' => $models->get($row->content_model_id)?->title,
                        'titleFieldName' => $models->get($row->content_model_id)?->title_field_name,
                    ],
                ],
                'menuItem' => ['title' => $row->title, 'parentId' => $row->menu_id],
                'category', 'videoCategory' => ['title' => $row->name],
                'information', 'setting' => ['title' => $row->key],
                'user' => ['title' => trim("{$row->firstname} {$row->lastname}")],
                default => ['title' => $row->title],
            };

            $described[] = ['type' => $type, 'id' => $row->id ?? null, 'isDraft' => $isDraft, ...$details];
        }

        return $described;
    }

    /**
     * @return array<string, string>
     */
    private function shortTexts(object $item): array
    {
        $index = json_decode((string) $item->content_model_data, true)['index'] ?? null;

        return array_filter(is_array($index) ? $index : [], fn ($value) => is_string($value) && $value !== '' && mb_strlen($value) <= 300);
    }

    /**
     * @return list<PermissionList>
     */
    private function readers(string $type): array
    {
        return match ($type) {
            'article', 'category' => self::NEWS,
            'setting' => [PermissionList::MANAGE_APP_SETTINGS],
            'user' => [PermissionList::VIEW_USERS],
            default => self::CONTENT,
        };
    }

    /**
     * @param  list<string>  $columns
     * @return Collection<int, \stdClass>
     */
    private function rows(string $table, array $columns, string $path): Collection
    {
        // A slash is written in several ways inside a JSON: the database looks
        // for the name of the file, and the whole path is compared here
        $name = '%'.preg_replace('/[^A-Za-z0-9.\-]/', '_', basename($path)).'%';
        $pattern = $this->pattern($path);

        return DB::table($table)
            ->where(function (Builder $query) use ($columns, $name) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', $name);
                }
            })
            ->get()
            ->filter(fn (object $row) => collect($columns)
                ->contains(fn (string $column) => preg_match($pattern, (string) $row->{$column}) === 1))
            ->values();
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $values
     */
    private function rewrite(string $table, array $columns, object $row, string $from, string $to, array $values = []): void
    {
        foreach ($columns as $column) {
            $text = preg_replace_callback(
                $this->pattern($from),
                // Written as it was: "\/" inside a JSON, "\\\/" inside a JSON in a JSON
                fn (array $match) => str_replace('/', ($match[1] ?? '').'/', $to),
                (string) $row->{$column},
            );

            if ($text !== null && $text !== (string) $row->{$column}) {
                $values[$column] = $text;
            }
        }

        $keys = $table === 'page_section' ? ['page_id', 'section_id', 'link_id'] : ['id'];

        DB::table($table)->where(array_intersect_key((array) $row, array_flip($keys)))->update($values);
    }

    /**
     * The path, and not the end or the start of a longer one.
     */
    private function pattern(string $path): string
    {
        $parts = array_map(fn (string $part) => preg_quote($part, '~'), explode('/', $path));
        $first = array_shift($parts);

        foreach ($parts as $index => $part) {
            // The first slash tells how the others are written
            $first .= ($index === 0 ? '(\\\\*)' : '\\\\*').'/'.$part;
        }

        return '~(?:(?<![\w-])|(?<=\\\\[nrt]))'.$first.'(?![\w-])~';
    }

    private function keyOf(string $type, object $row): string
    {
        return $type === 'section'
            ? 'section:'.ContentHistory::sectionKey($row->page_id, $row->section_id, $row->link_id)
            : "{$type}:{$row->id}";
    }

    private function rowOf(string $type, string $key): ?\stdClass
    {
        [$table] = self::SOURCES[$type];

        if ($type !== 'section') {
            return DB::table($table)->find($key);
        }

        [$pageId, $sectionId, $linkId] = array_pad(explode(':', $key, 3), 3, null);

        return DB::table($table)->where('page_id', $pageId)->where('section_id', $sectionId)->where('link_id', $linkId)->first();
    }
}
