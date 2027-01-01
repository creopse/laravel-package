<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Models\AppInformation;

/**
 * The pages that the links of the newsletter open, outside of the design of
 * the site.
 */
trait ShowsNewsletterPage
{
    use FindsVisitorLocale;

    private function siteName(): string
    {
        return AppInformation::where('key', 'name')->value('value') ?: config('app.name');
    }
}
