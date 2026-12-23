<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Database\Factories\UserFactory;
use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Notifications\ResetPasswordLink;
use Creopse\Creopse\Notifications\VerifyEmailLink;
use Illuminate\Auth\Passwords\CanResetPassword as CanResetPasswordTrait;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Traits\HasRoles;

/**
 * Creopse\Creopse\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property mixed $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class User extends Authenticatable implements Authorizable, CanResetPassword, HasLocalePreference, MustVerifyEmail
{
    use CanResetPasswordTrait, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * The only attributes to keep when a user is serialized as the author of
     * something anyone can read. See also PublicUserResource.
     *
     * @var array<int, string>
     */
    public const PUBLIC_ATTRIBUTES = ['id', 'avatar', 'username', 'lastname', 'firstname'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'uid',
        'avatar',
        'username',
        'lastname',
        'firstname',
        'email',
        'password',
        'phone',
        'address',
        'location',
        'account_status',
        'preferences',
        'auth_type',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_logged_in_at' => 'datetime',
        'preferences' => 'array',
        'location' => 'array',
    ];

    /**
     * The relationships that should always be loaded.
     *
     * @var array<int, string>
     */
    protected $with = ['profile', 'place'];

    /**
     * Get the user's preferred locale.
     */
    public function preferredLocale(): string
    {
        return $this->preferences['locale'] ?? App::currentLocale();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailLink);
    }

    /**
     * Get the profile associated with the user.
     */
    public function profile(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the place associated with the user.
     */
    public function place(): HasOne
    {
        return $this->hasOne(UserPlace::class);
    }

    /**
     * Get all of the devices for the user.
     */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /**
     * Get all of the sessions for the user.
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    /**
     * Whether the account manages the site, and does not only visit it: it has
     * an admin profile, or a permission that members of the site do not have.
     */
    public function hasAdminAccess(): bool
    {
        if ($this->managesSite()) {
            return true;
        }

        // A site has its own model of this account, and roles are saved for one
        // of the two models only
        return static::class !== self::class && ((new self)->newQuery()->find($this->getKey())?->managesSite() ?? false);
    }

    private function managesSite(): bool
    {
        return $this->profile_type === ProfileType::ADMIN->value
            || $this->getAllPermissions()
                ->where('guard_name', AccessGuard::ADMIN->value)
                ->pluck('name')
                ->diff(UserRole::USER->defaultPermissions())
                ->isNotEmpty();
    }

    /**
     * Whether the account may sign in to the admin panel. One that has no
     * profile yet may: it is asked for it there, unless it is known to be the
     * one of a visitor of the site.
     */
    public function canOpenAdmin(): bool
    {
        if ($this->profile_type) {
            return $this->profile_type === ProfileType::ADMIN->value;
        }

        return $this->hasAdminAccess() || $this->roles->isEmpty();
    }

    /**
     * Sign the user out everywhere: delete their API tokens and, when
     * sessions are stored in the database, their web sessions. Sessions
     * kept by another driver can't be listed per user - they are still
     * refused by EnsureAccountIsActive once the account is disabled.
     *
     * The session and token the current request uses can be kept, so a
     * user changing their own password stays signed in where they are.
     */
    public function revokeAllSessions(?string $exceptSessionId = null, ?int $exceptTokenId = null): void
    {
        // The next sign-in asks for a code again, on every device
        TrustedDevice::where('user_id', $this->id)->delete();

        $this->tokens()
            ->when($exceptTokenId, fn ($query) => $query->whereKeyNot($exceptTokenId))
            ->delete();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $this->id)
                ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        }
    }

    /**
     * Get all of the news comments for the user.
     */
    public function newsComments(): HasMany
    {
        return $this->hasMany(NewsComment::class);
    }

    /**
     * Get all of the news articles for the user.
     */
    public function newsArticles(): HasMany
    {
        return $this->hasMany(NewsArticle::class);
    }

    /**
     * Get user fullname.
     */
    public function getFullnameAttribute()
    {
        return $this->firstname.' '.$this->lastname;
    }

    /**
     * Get avatar url from user path.
     */
    public function getAvatarUrlAttribute()
    {
        if ($this->avatar) {
            return Str::isUrl($this->avatar, ['http', 'https']) ? $this->avatar : Storage::disk('public')->url($this->avatar);
        }

        return null;
    }

    /**
     * Admin Profile accessor
     *
     * @return bool
     */
    public function getHasAdminProfileAttribute()
    {
        return $this->profile_type == ProfileType::ADMIN->value;
    }

    /**
     * Admin Profile scope
     *
     * @return Builder
     */
    public function scopeWhereHasAdminProfile(Builder $builder)
    {
        return $builder->where('profile_type', ProfileType::ADMIN->value);
    }

    protected static function newFactory()
    {
        return UserFactory::new();
    }
}
