<?php

namespace Creopse\Creopse\Models;

use Creopse\Creopse\Enums\MediaFileType;
use Creopse\Creopse\Services\ImageVariants;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class MediaFile extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['sender'];

    protected $casts = [
        'additional_metadata' => 'array',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * What the file shows, one text per language. Empty everywhere, it is not set.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function alt(): Attribute
    {
        return Attribute::make(set: function (?string $value) {
            $value = trim((string) $value);
            $texts = json_decode($value, true);

            return $value === '' || (is_array($texts) && ! array_filter($texts, filled(...))) ? null : $value;
        });
    }

    /**
     * Get media url from file path.
     */
    public function getMediaUrlAttribute()
    {
        if (app()->environment('local', 'development')) {
            if ($this->foreign_url) {
                return $this->foreign_url;
            }
        }

        if ($this->path) {
            return Storage::disk('public')->url($this->path);
        }

        return null;
    }

    /**
     * The lighter image to list the file with, when there is one.
     */
    public function getThumbnailUrlAttribute(): ?string
    {
        // An enum until the file just created is read again
        $type = $this->getAttribute('type');
        $type = $type instanceof MediaFileType ? $type : MediaFileType::tryFrom((int) $type);

        if (! $this->path || ! in_array($type, [MediaFileType::IMAGE, MediaFileType::VIDEO], true)) {
            return null;
        }

        return app(ImageVariants::class)->preview($this->path, $type === MediaFileType::VIDEO);
    }
}
