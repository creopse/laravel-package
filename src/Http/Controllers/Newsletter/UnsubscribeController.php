<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\NewsletterEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The link at the end of each message. Its signature is the proof that it
 * comes from the message.
 */
class UnsubscribeController extends Controller
{
    /**
     * Only ask: some mailboxes open every link to check it.
     */
    public function show(Request $request): View
    {
        return $this->page($request, false);
    }

    /**
     * Also called by the unsubscribe button of the mail services.
     */
    public function store(Request $request, int $id): View
    {
        NewsletterEmail::whereKey($id)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);

        return $this->page($request, true);
    }

    private function page(Request $request, bool $done): View
    {
        app()->setLocale($request->getPreferredLanguage([config('app.locale'), 'fr', 'en']) ?? config('app.locale'));

        return view('creopse::unsubscribe', [
            'name' => AppInformation::where('key', 'name')->value('value') ?: config('app.name'),
            'action' => $request->getRequestUri(),
            'done' => $done,
        ]);
    }
}
