<?php

namespace Creopse\Creopse\Traits;

use Illuminate\Http\Request;

trait FindsVisitorLocale
{
    /**
     * That of the browser, when Creopse has it.
     */
    private function visitorLocale(Request $request): string
    {
        return $request->getPreferredLanguage([config('app.locale'), 'fr', 'en']) ?? config('app.locale');
    }
}
