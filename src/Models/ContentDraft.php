<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Changes of a content that are not on the site yet.
 *
 * @property int $id
 * @property string $type
 * @property string $key
 * @property string $state
 * @property string|null $base_updated_at
 * @property int $revision
 * @property int|null $user_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $user
 */
class ContentDraft extends Model
{
    protected $guarded = [];

    protected $casts = [
        'revision' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
