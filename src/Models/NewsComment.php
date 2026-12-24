<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\PermissionList;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class NewsComment extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['author'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Published or hidden, it no longer waits for anyone
        static::updating(function (NewsComment $comment) {
            if ($comment->isDirty('is_active')) {
                $comment->reviewed_at = now();
            }
        });
    }

    /**
     * Those that no moderator has seen, and that the site does not show.
     *
     * @param  Builder<NewsComment>  $query
     */
    public function scopeAwaitingApproval(Builder $query): void
    {
        $query->where('is_active', false)->whereNull('reviewed_at');
    }

    public function isAwaitingApproval(): bool
    {
        return ! $this->is_active && ! $this->reviewed_at;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<NewsArticle, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(NewsArticle::class, 'article_id');
    }

    /**
     * Moderators read every comment and the e-mail of its author.
     */
    public static function canModerate(?Authenticatable $user): bool
    {
        return $user instanceof Authorizable && $user->can(PermissionList::MANAGE_NEWS->value);
    }

    /**
     * Limit the query to the comments the given user can read: the active
     * ones and their own, or all of them for a moderator.
     *
     * @param  Builder<NewsComment>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): void
    {
        if (self::canModerate($user)) {
            return;
        }

        $query->where(function ($q) use ($user) {
            $q->where('is_active', true);

            if ($user) {
                $q->orWhere('author_id', $user->getAuthIdentifier());
            }
        });
    }

    public function isVisibleTo(?Authenticatable $user): bool
    {
        return $this->is_active || $this->isEmailVisibleTo($user);
    }

    public function isEmailVisibleTo(?Authenticatable $user): bool
    {
        return ($user && $this->author_id === $user->getAuthIdentifier()) || self::canModerate($user);
    }
}
