<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Models\Redirect;
use Creopse\Creopse\Services\Redirects;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Looks for a redirect once the site has answered that a page does not exist.
 * The pages that exist cost nothing more.
 *
 * It wraps the whole application, as an unknown address reaches no route.
 */
class HandleMissingPages
{
    private const USED = 'creopse.redirect_used';

    private const MISSING = 'creopse.missing_page';

    public function __construct(private readonly Redirects $redirects) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404 || ! $request->isMethodSafe() || Functions::isApiRequest($request)) {
            return $response;
        }

        try {
            $address = Redirects::normalize($request->getRequestUri());
            $asked = $request->attributes->get(ReadLanguageOfAddress::ASKED);
            $redirect = null;

            // One written for this language comes first
            if (is_string($asked) && $redirect = $this->redirects->find(Redirects::normalize($asked))) {
                $address = Redirects::normalize($asked);
            }

            $redirect ??= $this->redirects->find($address);

            if ($redirect) {
                $request->attributes->set(self::USED, $redirect);

                return $this->redirectTo($request, $redirect, $this->redirects->targetFor($redirect, $address));
            }

            $request->attributes->set(self::MISSING, true);
        } catch (Throwable $e) {
            // Such as a site that is updated, but whose migrations have not run
            report($e);
        }

        return $response;
    }

    /**
     * The counts are written once the visitor has the answer.
     */
    public function terminate(Request $request, Response $response): void
    {
        $redirect = $request->attributes->get(self::USED);

        try {
            if ($redirect instanceof Redirect) {
                $this->redirects->markUsed($redirect);
            } elseif ($request->attributes->get(self::MISSING)) {
                $this->redirects->recordMissing($request);
            }
        } catch (Throwable) {
            // Two visitors on the same new address, for one: only a count is lost
        }
    }

    private function redirectTo(Request $request, Redirect $redirect, string $target): Response
    {
        $url = str_starts_with($target, '/') ? $request->root().$this->inLanguageOfPage($target) : $target;

        // The pages load each other with a script, which cannot follow a
        // redirect to another site
        if ($request->header('X-Inertia') && ! $this->redirects->isOnThisSite($url)) {
            return Inertia::location($url);
        }

        // Otherwise a browser keeps a 301 for good, a wrong one included
        return redirect()->away($url, $redirect->is_permanent ? 301 : 302, ['Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * A target that names its language, or that is not a page, stays as it is.
     */
    private function inLanguageOfPage(string $target): string
    {
        $languages = app(SiteLanguages::class);
        $named = preg_match('~^/('.implode('|', SiteLanguages::AVAILABLE).')(?=[/?#]|$)~', $target);

        return $named || ! $languages->isPage($target) ? $target : $languages->localize($target);
    }
}
