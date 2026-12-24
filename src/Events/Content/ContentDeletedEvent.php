<?php

namespace Creopse\Creopse\Events\Content;

class ContentDeletedEvent extends ContentEvent
{
    /**
     * @param  bool  $permanently  false when the content is in the trash
     * @param  array<string, mixed>  $attributes  what it held, as in the database
     */
    public function __construct(
        string $type,
        int $id,
        public readonly bool $permanently,
        public readonly array $attributes,
    ) {
        parent::__construct($type, $id);
    }
}
