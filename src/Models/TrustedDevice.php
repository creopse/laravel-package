<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A browser that signs in without a code. Its cookie holds the token, the
 * database only its hash.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $name
 * @property string|null $ip_address
 * @property CarbonInterface|null $last_used_at
 * @property CarbonInterface $expires_at
 */
class TrustedDevice extends Model
{
    use Prunable;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'last_used_at' => 'datetime',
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
     * @return Builder<TrustedDevice>
     */
    public function prunable(): Builder
    {
        return self::where('expires_at', '<', now());
    }
}
