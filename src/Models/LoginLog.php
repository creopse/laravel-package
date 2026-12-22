<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Helpers\UserAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * What happened around the sign-in of the accounts that manage the site.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $event
 * @property string|null $identifier
 * @property string|null $ip_address
 * @property string|null $device
 * @property-read User|null $user
 */
class LoginLog extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * Write an event of an account that manages the site. The visitors who
     * have an account on the public site are not followed.
     */
    public static function record(LoginLogEvent $event, ?User $user, Request $request): void
    {
        if ($user?->hasAdminAccess()) {
            self::write($event, $user, $request);
        }
    }

    /**
     * Write a sign-in to the admin panel with an unknown account. The
     * identifier is kept only if it is an e-mail address: anything else may
     * be a password typed in the wrong field.
     */
    public static function recordUnknown(string $identifier, Request $request): void
    {
        self::write(LoginLogEvent::LOGIN_FAILED, null, $request, filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : null);
    }

    private static function write(LoginLogEvent $event, ?User $user, Request $request, ?string $identifier = null): void
    {
        self::create([
            'user_id' => $user?->id,
            'event' => $event->value,
            'identifier' => $identifier ? Str::limit($identifier, 250, '') : null,
            'ip_address' => $request->ip(),
            'device' => UserAgent::describe($request->userAgent()),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return Builder<LoginLog>
     */
    public function prunable(): Builder
    {
        return self::where('created_at', '<', now()->subYear());
    }
}
