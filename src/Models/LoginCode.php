<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A code that is waited for: sent by e-mail, or given by an app. Neither the code nor the token of the request it
 * answers is stored, only their hashes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $purpose
 * @property string $code_hash
 * @property string|null $guard
 * @property bool $remember
 * @property int $attempts
 * @property CarbonInterface $sent_at
 * @property CarbonInterface $expires_at
 * @property-read User|null $user
 */
class LoginCode extends Model
{
    use Prunable;

    public const PURPOSE_LOGIN = 'login';

    /** The code comes from the authenticator app: none is sent */
    public const PURPOSE_APP = 'app';

    public const PURPOSE_ENABLE = 'enable';

    protected $guarded = [];

    protected $casts = [
        'remember' => 'boolean',
        'attempts' => 'integer',
        'sent_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<LoginCode>
     */
    public function prunable(): Builder
    {
        return self::where('expires_at', '<', now()->subDay());
    }
}
