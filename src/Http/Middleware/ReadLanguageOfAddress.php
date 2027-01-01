<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Takes the language out of the address of a page, before its route is looked
 * for.
 */
class ReadLanguageOfAddress
{
    /** The address as the visitor asked for it */
    public const ASKED = 'creopse.asked_address';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $languages = app(SiteLanguages::class);
        $path = $request->getPathInfo();

        if (Functions::isApiRequest($request) || ! $languages->isPage($path) || ! $languages->enabled()) {
            return $next($request);
        }

        preg_match('~^/('.implode('|', SiteLanguages::AVAILABLE).')(/.*)?$~', $path, $parts);
        $language = $parts[1] ?? null;
        $page = ($parts[2] ?? '') ?: '/';

        if ($language === null || $this->isOwnRoute($request, $language)) {
            $languages->show($languages->default());

            return $next($request);
        }

        if (! $languages->isPage($page)) {
            return $next($request);
        }

        $languages->show($language);

        if ($language === $languages->default()) {
            if ($request->isMethodSafe()) {
                // A page has one address per language, not two. For an hour: the
                // default language can change.
                $query = $request->getQueryString();

                return redirect()->away($request->root().$page.($query === null ? '' : "?{$query}"), 301, ['Cache-Control' => 'private, max-age=3600']);
            }
        } else {
            Inertia::resolveUrlUsing(fn (Request $request) => Str::start(Str::after(
                app(SiteLanguages::class)->localize($request->fullUrl()),
                $request->getSchemeAndHttpHost(),
            ), '/'));
            // The links between the pages of a list
            Paginator::currentPathResolver(fn () => app(SiteLanguages::class)->url(request()));
        }

        $this->rewrite($request, $page);

        return $next($request);
    }

    /**
     * Whether the site itself made a page at "/en" or "/en/…": it stays as it is.
     */
    private function isOwnRoute(Request $request, string $language): bool
    {
        try {
            return explode('/', trim(Route::getRoutes()->match($request)->uri(), '/'))[0] === $language;
        } catch (HttpExceptionInterface) {
            return false;
        }
    }

    /**
     * The same request, for another path. Not a copy: what is done once the
     * page is sent reads this one.
     */
    private function rewrite(Request $request, string $page): void
    {
        $asked = $request->getRequestUri();
        $query = $request->server->get('QUERY_STRING');
        $server = [...$request->server->all(), 'REQUEST_URI' => $request->getBaseUrl().$page.((string) $query === '' ? '' : "?{$query}")];

        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            [...$request->attributes->all(), self::ASKED => $asked],
            $request->cookies->all(),
            $request->files->all(),
            $server,
            $request->getContent(),
        );
    }
}
