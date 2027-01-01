<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Creopse\Creopse\Services\Redirects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * An address that visitors asked for and that leads to nothing.
 *
 * @property int $id
 * @property string $path
 * @property string $path_hash
 * @property string|null $referer the last page that led there
 * @property int $hits
 * @property bool $is_ignored
 * @property CarbonInterface|null $last_seen_at
 */
class MissingPage extends Model
{
    use Prunable;

    /**
     * After this many days without a visit, an address is forgotten.
     */
    private const KEPT_DAYS = 90;

    protected $guarded = [];

    protected $hidden = ['path_hash'];

    protected $casts = [
        'is_ignored' => 'boolean',
        'hits' => 'integer',
        'last_seen_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (MissingPage $page) {
            $page->path_hash = Redirects::hash($page->path);
        });
    }

    /**
     * @return Builder<MissingPage>
     */
    public function prunable(): Builder
    {
        return static::where('last_seen_at', '<', now()->subDays(self::KEPT_DAYS));
    }
}
