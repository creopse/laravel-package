<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a content was after one of its changes.
 *
 * @property int $id
 * @property string $type
 * @property string $key
 * @property array<string, mixed> $state
 * @property int|null $user_id
 * @property CarbonInterface|null $restored_from
 * @property CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class ContentVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'state' => 'array',
        'restored_from' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
