<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Traits\ShowsNewsletterPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The link at the end of each message. Its signature is the proof that it
 * comes from the message.
 */
class UnsubscribeController extends Controller
{
    use ShowsNewsletterPage;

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
        NewsletterEmail::whereKey($id)->whereNull('unsubscribed_at')
            ->update(['unsubscribed_at' => now(), 'confirmation_sent_at' => null]);

        return $this->page($request, true);
    }

    private function page(Request $request, bool $done): View
    {
        app()->setLocale($this->visitorLocale($request));

        return view('creopse::unsubscribe', [
            'name' => $this->siteName(),
            'action' => $request->getRequestUri(),
            'done' => $done,
        ]);
    }
}
