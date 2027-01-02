<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a request to the assistant has used, and its price in dollars. Neither
 * the texts nor the images are kept.
 */
class AssistantRequest extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'cost' => 'float',
    ];
}
