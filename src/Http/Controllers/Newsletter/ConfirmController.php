<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Services\NewsletterConfirmation;
use Creopse\Creopse\Traits\ShowsNewsletterPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The link sent to an address typed in the form of the site.
 */
class ConfirmController extends Controller
{
    use ShowsNewsletterPage;

    /**
     * Only ask: some mailboxes open every link to check it.
     */
    public function show(Request $request): Response
    {
        return $this->page($request, $request->hasValidRelativeSignature() ? 'ask' : 'expired');
    }

    public function store(Request $request, int $id, string $hash): Response
    {
        return $this->page(
            $request,
            $request->hasValidRelativeSignature() && NewsletterConfirmation::confirm($id, $hash) ? 'done' : 'expired',
        );
    }

    private function page(Request $request, string $state): Response
    {
        app()->setLocale($this->visitorLocale($request));

        return response()->view('creopse::newsletter-page', [
            'name' => $this->siteName(),
            'title' => __('creopse::newsletter.confirmation.action'),
            'text' => __("creopse::newsletter.confirmation.{$state}"),
            'action' => $state === 'ask' ? $request->getRequestUri() : null,
        ], $state === 'expired' ? 403 : 200);
    }
}
