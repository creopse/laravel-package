<?php

namespace Creopse\Creopse\Traits;

use Creopse\Creopse\Models\AppInformation;
use Illuminate\Http\Request;

/**
 * The pages that the links of the newsletter open, outside of the design of
 * the site.
 */
trait ShowsNewsletterPage
{
    /**
     * That of the browser, when Creopse has it.
     */
    private function visitorLocale(Request $request): string
    {
        return $request->getPreferredLanguage([config('app.locale'), 'fr', 'en']) ?? config('app.locale');
    }

    private function siteName(): string
    {
        return AppInformation::where('key', 'name')->value('value') ?: config('app.name');
    }
}
