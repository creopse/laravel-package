<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Creopse\Creopse\Services\Redirects;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $source an address of the site, which can end with "/*"
 * @property string $source_hash
 * @property string $target an address of the site, or a full one
 * @property bool $is_permanent
 * @property int $hits
 * @property CarbonInterface|null $last_used_at
 */
class Redirect extends Model
{
    protected $guarded = [];

    protected $hidden = ['source_hash'];

    protected $casts = [
        'is_permanent' => 'boolean',
        'hits' => 'integer',
        'last_used_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Redirect $redirect) {
            $redirect->source_hash = Redirects::hash($redirect->source);
        });
    }
}
