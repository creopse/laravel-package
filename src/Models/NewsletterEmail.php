<?php

namespace Creopse\Creopse\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $email
 * @property CarbonInterface|null $unsubscribed_at
 */
class NewsletterEmail extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'unsubscribed_at' => 'datetime',
    ];
}
