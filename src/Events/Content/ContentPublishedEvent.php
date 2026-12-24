<?php

namespace Creopse\Creopse\Events\Content;

/**
 * The public can read the content from now on. An article published for later sends it
 * when its time comes, for which the scheduler of the server must run.
 *
 * Articles and items only: a page or a file is public as soon as it exists.
 */
class ContentPublishedEvent extends ContentEvent
{
    //
}
