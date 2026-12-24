<?php

namespace Creopse\Creopse\Events\Content;

use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Something happened to a content of the site. Sent once everything is saved, its
 * categories or its sections included, whoever changed it: the panel, a command or
 * a plugin.
 */
abstract class ContentEvent
{
    public const ARTICLE = 'article';

    public const PAGE = 'page';

    // An item of a content model
    public const ITEM = 'item';

    public const MEDIA = 'media';

    public const TYPES = [
        self::ARTICLE => NewsArticle::class,
        self::PAGE => Page::class,
        self::ITEM => ContentModelItem::class,
        self::MEDIA => MediaFile::class,
    ];

    public function __construct(public readonly string $type, public readonly int $id) {}

    /**
     * The content as it is now, even in the trash, or null when it is gone.
     */
    public function content(): ?Model
    {
        return (self::TYPES[$this->type])::query()->withoutGlobalScope(SoftDeletingScope::class)->find($this->id);
    }
}
