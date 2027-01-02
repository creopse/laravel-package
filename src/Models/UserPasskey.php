<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A key kept by a device, which signs in with the fingerprint, the face or the
 * code of that device. The site only has its public part.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $credential_hash
 * @property array<string, mixed> $credential
 * @property CarbonInterface|null $last_used_at
 * @property CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class UserPasskey extends Model
{
    protected $guarded = [];

    protected $hidden = ['credential_hash', 'credential'];

    protected $casts = [
        'credential' => 'array',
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
