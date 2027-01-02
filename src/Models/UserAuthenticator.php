<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The authenticator app of an account. Its secret is encrypted, and the
 * recovery codes are only known by their hashes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $secret
 * @property array<int, string> $recovery_codes
 * @property int $last_step
 * @property CarbonInterface|null $last_used_at
 * @property CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class UserAuthenticator extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret', 'recovery_codes', 'last_step'];

    protected $casts = [
        'secret' => 'encrypted',
        'recovery_codes' => 'array',
        'last_step' => 'integer',
        'last_used_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
