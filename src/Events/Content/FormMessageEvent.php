<?php

namespace Creopse\Creopse\Events\Content;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A visitor sent a message with a form of the site.
 */
class FormMessageEvent
{
    use Dispatchable;

    public function __construct(public int $messageId) {}
}
