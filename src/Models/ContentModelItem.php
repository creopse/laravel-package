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

class ContentModelItem extends Model
{
    use HasFactory;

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
