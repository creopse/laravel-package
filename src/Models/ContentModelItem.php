<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Casts\Json;
use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\MySqlConnection;
use InvalidArgumentException;

class ContentModelItem extends Model
{
    use HasFactory;

    private const NUMBER_PATTERN = '^-?[0-9]+([.][0-9]+)?$';

    protected $guarded = [];

    protected $with = ['relatedItems', 'createdByUser'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
        'content_model_data' => Json::class,
    ];

    /**
     * Content editors read every item, active or not, and its author.
     */
    public static function canReadAll(?Authenticatable $user): bool
    {
        if (! $user instanceof Authorizable) {
            return false;
        }

        foreach ([
            PermissionList::VIEW_CONTENT,
            PermissionList::MANAGE_CONTENT,
            PermissionList::USE_VISUAL_EDITOR,
        ] as $permission) {
            if ($user->can($permission->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Limit the query to the items the given user can read: the active ones
     * and those they submitted, or all of them for a content editor.
     *
     * @param  Builder<ContentModelItem>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): void
    {
        if (self::canReadAll($user)) {
            return;
        }

        $query->where(function ($q) use ($user) {
            $q->where('is_active', true);

            if ($user) {
                $q->orWhere(fn ($own) => $own
                    ->where('created_by_type', ItemCreatorType::USER->value)
                    ->where('created_by', $user->getAuthIdentifier()));
            }
        });
    }

    /**
     * Limit the query to the items whose title or data hold a text.
     *
     * @param  Builder<ContentModelItem>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $searches = [mb_strtolower($text)];

        // Items saved by Creopse 0.2 hold escaped accents (\u00e9) on MariaDB
        foreach ([$text, mb_strtolower($text)] as $variant) {
            $searches[] = addcslashes(substr((string) json_encode($variant), 1, -1), '\\');
        }

        $query->where(function ($q) use ($searches) {
            $q->whereRaw('LOWER(title) LIKE ?', ['%'.$searches[0].'%']);

            foreach (array_unique($searches) as $search) {
                $q->orWhereRaw('LOWER(CAST(content_model_data AS CHAR)) LIKE ?', ['%'.mb_strtolower($search).'%']);
            }
        });
    }

    /**
     * Limit the query to the items whose indexed field passes a comparison.
     *
     * The value comes from the URL, so always as a text: on MySQL and MariaDB,
     * the numbers are compared as numbers (9 < 100) and the partial searches
     * ignore the case, like the search in the titles.
     *
     * @param  Builder<ContentModelItem>  $query
     */
    public function scopeWhereIndexed(Builder $query, string $key, string $operator, string|int|float|bool $value): void
    {
        $column = "content_model_data->index->{$key}";

        if (! self::usesMySql($query)) {
            $query->where($column, $operator, $operator === 'like' ? "%{$value}%" : $value);

            return;
        }

        $text = self::indexedText($key);

        if ($operator === 'like') {
            $query->whereRaw("{$text} LIKE ?", ["%{$value}%"]);
        } elseif (is_numeric($value) && in_array($operator, ['>', '>=', '<', '<='], true)) {
            // A field may also hold dates, compared to a year as texts
            $query->whereRaw(
                "CASE WHEN {$text} REGEXP ? THEN CAST({$text} AS DECIMAL(40, 10)) {$operator} CAST(? AS DECIMAL(40, 10)) ELSE {$text} {$operator} ? END",
                [self::NUMBER_PATTERN, (string) $value, (string) $value]
            );
        } else {
            $query->where($column, $operator, $value);
        }
    }

    /**
     * Limit the query to the items whose indexed list or object holds a value.
     * Only MySQL and MariaDB can run it.
     *
     * @param  Builder<ContentModelItem>  $query
     */
    public function scopeWhereIndexedContains(Builder $query, string $key, string|int|float|bool $value): void
    {
        $path = self::indexedPath($key);
        $values = "JSON_EXTRACT(content_model_data, '{$path}.*', '{$path}[*]')";

        // The same number may be stored as a number or as a text
        $candidates = is_numeric($value) ? [$value + 0, (string) $value] : [$value];

        $query->where(function ($q) use ($values, $candidates) {
            foreach ($candidates as $candidate) {
                $q->orWhereRaw("JSON_CONTAINS({$values}, ?)", [json_encode($candidate)]);
            }
        });
    }

    /**
     * Sort on an indexed field: its numbers in their order, then its texts.
     *
     * @param  Builder<ContentModelItem>  $query
     */
    public function scopeOrderByIndexed(Builder $query, string $key, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if (! self::usesMySql($query)) {
            $query->orderBy("content_model_data->index->{$key}", $direction);

            return;
        }

        $text = self::indexedText($key);

        $query
            ->orderByRaw("CASE WHEN {$text} REGEXP ? THEN CAST({$text} AS DECIMAL(40, 10)) END {$direction}", [self::NUMBER_PATTERN])
            ->orderByRaw("{$text} {$direction}");
    }

    /**
     * @param  Builder<ContentModelItem>  $query
     */
    private static function usesMySql(Builder $query): bool
    {
        return $query->getConnection() instanceof MySqlConnection;
    }

    /**
     * The key ends up in the SQL: nothing else than a plain name may pass.
     */
    private static function indexedPath(string $key): string
    {
        if (! preg_match('/^[a-zA-Z0-9_]+$/D', $key)) {
            throw new InvalidArgumentException("Invalid index key [{$key}].");
        }

        return "$.index.\"{$key}\"";
    }

    /**
     * The conversion gives the text the usual collation, which ignores the
     * case and the accents: MySQL compares the JSON texts byte by byte.
     */
    private static function indexedText(string $key): string
    {
        return "CONVERT(JSON_UNQUOTE(JSON_EXTRACT(content_model_data, '".self::indexedPath($key)."')) USING utf8mb4)";
    }

    public function isVisibleTo(?Authenticatable $user): bool
    {
        return $this->is_active || $this->isSubmittedBy($user) || self::canReadAll($user);
    }

    public function isSubmittedBy(?Authenticatable $user): bool
    {
        return $user !== null
            && $this->created_by !== null
            && $this->created_by_type === ItemCreatorType::USER->value
            && (string) $this->created_by === (string) $user->getAuthIdentifier();
    }

    /**
     * Remove from the loaded relations what the given user can't read: the
     * contact details of the author, and the related items hidden to them.
     */
    public function hidePrivateDataFrom(?Authenticatable $user): static
    {
        if (self::canReadAll($user)) {
            return $this;
        }

        if ($this->relationLoaded('createdByUser')) {
            $this->createdByUser?->setVisible(User::PUBLIC_ATTRIBUTES);
        }

        if ($this->relationLoaded('relatedItems')) {
            $this->setRelation('relatedItems', $this->relatedItems
                ->filter(fn (self $item) => $item->isVisibleTo($user))
                ->each(fn (self $item) => $item->hidePrivateDataFrom($user))
                ->values());
        }

        return $this;
    }

    /**
     * @return BelongsTo<ContentModel, $this>
     */
    public function contentModel(): BelongsTo
    {
        return $this->belongsTo(ContentModel::class, 'content_model_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Define the relationship to link items
    /**
     * @return BelongsToMany<self, $this>
     */
    public function relatedItems(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'content_model_item_relationships',
            'item_id',
            'related_item_id'
        );
    }

    // Optionally define reverse relation (related to this item)
    /**
     * @return BelongsToMany<self, $this>
     */
    public function relatedTo(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'content_model_item_relationships',
            'related_item_id',
            'item_id'
        );
    }
}
