<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Helpers\SearchText;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds a content of the site by its name, for the search of the admin panel.
 *
 * The titles hold one text per language, as JSON. A LIKE on them would find the
 * codes of the languages, and miss an accent or a capital with some databases:
 * they are read here, without the rest of the content.
 */
class GlobalSearch
{
    // How many of each are listed
    private const LIMIT = 5;

    // A longer text is not a title
    private const TITLE_LENGTH = 300;

    /** @var list<string> */
    private array $words = [];

    private string $query = '';

    private string $text = '';

    public function __construct(private readonly PluginManager $plugins) {}

    /**
     * Each part is empty for a user who cannot read that content.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function for(Authorizable $user, string $query): array
    {
        $this->query = $query;
        $this->text = SearchText::normalize($query);
        $this->words = SearchText::words($query);

        $can = fn (PermissionList ...$permissions) => $this->words !== []
            && collect($permissions)->contains(fn (PermissionList $permission) => $user->can($permission->value));

        $content = $can(PermissionList::VIEW_CONTENT, PermissionList::MANAGE_CONTENT, PermissionList::USE_VISUAL_EDITOR);
        $news = $can(PermissionList::MANAGE_NEWS, PermissionList::CREATE_ARTICLE, PermissionList::EDIT_ARTICLE, PermissionList::DELETE_ARTICLE);

        return [
            'pages' => $content ? $this->titled(Page::query(), ['slug']) : [],
            'articles' => $news ? $this->titled(NewsArticle::query(), ['status']) : [],
            'contentModels' => $content ? $this->titled(ContentModel::query()) : [],
            'items' => $content ? $this->items() : [],
            'menus' => $content ? $this->titled(Menu::query()) : [],
            'media' => $can(PermissionList::VIEW_MEDIA) ? $this->media() : [],
            'users' => $can(PermissionList::VIEW_USERS) ? $this->users() : [],
            // Each one checks what the user can read
            'plugins' => $this->words !== [] ? $this->plugins->search($query, $user, self::LIMIT) : [],
        ];
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    private function titled(Builder $query, array $columns = []): array
    {
        return $this->best(
            $query->toBase()->select(['id', 'title', ...$columns])->lazyById(1000),
            fn (object $row) => SearchText::languages($row->title),
        )->map(fn (object $row) => (array) $row)->all();
    }

    /**
     * The name of an item is often one of its fields: its short texts count.
     *
     * @return list<array<string, mixed>>
     */
    private function items(): array
    {
        $models = ContentModel::get(['id', 'title', 'title_field_name'])->keyBy('id');

        $rows = ContentModelItem::query()->toBase()
            ->select(['id', 'title', 'content_model_id', 'content_model_data', 'is_active'])
            ->lazyById(200)
            ->filter(fn (object $row) => $models->has($row->content_model_id))
            ->map(function (object $row) {
                $data = json_decode((string) $row->content_model_data, true);
                $index = is_array($data) && is_array($data['index'] ?? null) ? $data['index'] : [];
                $row->content_model_data = array_filter(
                    $index,
                    fn ($value) => is_string($value) && $value !== '' && mb_strlen($value) <= self::TITLE_LENGTH,
                );

                return $row;
            });

        return $this->best(
            $rows,
            fn (object $row) => collect([$row->title, ...array_values($row->content_model_data)])
                ->flatMap(fn (?string $value) => SearchText::languages($value))->all(),
        )->map(fn (object $row) => [
            'id' => $row->id,
            'title' => $row->title,
            'isActive' => (bool) $row->is_active,
            'contentModelData' => ['index' => (object) $row->content_model_data],
            'contentModel' => [
                'id' => $row->content_model_id,
                'title' => $models[$row->content_model_id]->title,
                'titleFieldName' => $models[$row->content_model_id]->title_field_name,
            ],
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function media(): array
    {
        return $this->best(
            $this->containing(MediaFile::query(), ['name', 'title'])->without('sender')->get(),
            fn (MediaFile $file) => [(string) $file->title, (string) $file->name],
        )->map(fn (MediaFile $file) => [
            'id' => $file->id,
            'title' => $file->title ?: $file->name,
            'type' => $file->type,
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function users(): array
    {
        return $this->best(
            $this->containing(User::query(), ['firstname', 'lastname', 'username', 'email'])->get(),
            fn (User $user) => ["{$user->firstname} {$user->lastname}", "{$user->lastname} {$user->firstname}", (string) $user->username, (string) $user->email],
        )->map(fn (User $user) => [
            'id' => $user->id,
            'title' => $user->fullname,
            'email' => $user->email,
            'avatar' => $user->avatar_url,
        ])->all();
    }

    /**
     * There can be many users and files, and their names are plain text: the
     * database makes the first choice, and only the last ones are compared.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @param  list<string>  $columns
     * @return Builder<T>
     */
    private function containing(Builder $query, array $columns): Builder
    {
        return SearchText::whereContains($query, $columns, $this->query)->latest('id')->limit(200);
    }

    /**
     * Those that hold all the words: first the ones that start with the search,
     * then the ones with a word that does. The last created comes first.
     *
     * @template T of object
     *
     * @param  iterable<int, T>  $rows
     * @param  callable(T): array<int, string>  $texts
     * @return Collection<int, T>
     */
    private function best(iterable $rows, callable $texts): Collection
    {
        $found = [];

        foreach ($rows as $row) {
            $rank = $this->rank($texts($row));

            if ($rank !== null) {
                $found[] = [$rank, -$row->id, $row];
            }
        }

        usort($found, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return collect(array_slice($found, 0, self::LIMIT))->map(fn (array $entry) => $entry[2])->values();
    }

    /**
     * @param  array<int, string>  $texts
     */
    private function rank(array $texts): ?int
    {
        $texts = array_map(SearchText::normalize(...), $texts);
        $all = implode("\n", $texts);

        foreach ($this->words as $word) {
            if (! str_contains($all, $word)) {
                return null;
            }
        }

        $rank = 3;

        foreach ($texts as $text) {
            $rank = min($rank, match (true) {
                str_starts_with($text, $this->text) => 0,
                str_contains(" {$text}", " {$this->text}") => 1,
                str_contains($text, $this->text) => 2,
                default => 3,
            });
        }

        return $rank;
    }
}
