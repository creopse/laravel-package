<?php

namespace Creopse\Creopse\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property string|null $display_name
 * @property string|null $description
 */
class Permission extends SpatiePermission
{
    public $guarded = [];
}
