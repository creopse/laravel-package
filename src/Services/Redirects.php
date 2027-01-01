<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\MissingPage;
use Creopse\Creopse\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Sends the old addresses of the site to the new ones, and keeps those that
 * lead to nothing.
 *
 * A redirect only answers for an address without a page: it can never hide one.
 */
class Redirects
{
    /**
     * At the end of a source, stands for everything that follows. At the end
     * of a target, is replaced by it.
     */
    private const REST = '/*';

    private const MAX_LENGTH = 500;

    /**
     * Beyond, the robots that try addresses at random would fill the table.
     */
    private const MAX_MISSING_PAGES = 1000;

    private const RECORDED_PER_MINUTE = 20;

    /**
     * What the robots look for to break into a site, whatever the site is.
     */
    private const PROBES = '~(^|/)\.|^/(wp-(admin|login|json|includes)|xmlrpc\.php|cgi-bin|phpmyadmin|pma|vendor)(/|\.|$)|^/wp-content/.*\.php$|\.(env|sql|bak|ini|log|sh|ya?ml|asp|aspx|jsp|cgi)$~i';

    /**
     * An address as it is kept and compared: "https://site.com/Old%20page/"
     * and "old page" both give "/old page". The query is kept as it is.
     */
    public static function normalize(string $address): string
    {
        $address = trim($address);

        if (preg_match('~^https?://[^/?#]*(.*)$~is', $address, $matches)) {
            $address = $matches[1];
        }

        [$address] = explode('#', $address, 2);
        [$path, $query] = [...explode('?', $address, 2), ''];

        $path = rawurldecode($path);
        // Some robots and very old pages do not send UTF-8
        $path = mb_check_encoding($path, 'UTF-8') ? $path : mb_convert_encoding($path, 'UTF-8', 'ISO-8859-1');
        $path = preg_replace('~[\x00-\x1F\x7F]~u', '', $path);
        $path = '/'.trim(preg_replace('~[/\\\\]+~', '/', $path), '/ ');

        return $query === '' ? $path : "$path?$query";
    }

    public static function hash(string $address): string
    {
        return sha1(mb_strtolower($address));
    }

    /**
     * The redirect of an address: its own first, then the one of its closest
     * parent.
     *
     * @param  Redirect|null  $candidate  one that is about to be saved
     */
    public function find(string $address, ?Redirect $candidate = null): ?Redirect
    {
        $sources = $this->sourcesFor($address);
        $found = Redirect::whereIn('source_hash', array_map(self::hash(...), $sources))
            ->when($candidate?->id, fn ($query, $id) => $query->whereKeyNot($id))
            ->get()
            ->when($candidate, fn ($redirects) => $redirects->push($candidate))
            ->keyBy(fn (Redirect $redirect) => self::hash($redirect->source));

        foreach ($sources as $source) {
            if ($redirect = $found->get(self::hash($source))) {
                return $redirect;
            }
        }

        return null;
    }

    /**
     * Where an address leads through this redirect.
     */
    public function targetFor(Redirect $redirect, string $address): string
    {
        [$path, $query] = [...explode('?', $address, 2), ''];
        $target = $redirect->target;

        if (str_ends_with($target, self::REST)) {
            $parent = mb_substr($redirect->source, 0, -1);
            $rest = str_ends_with($redirect->source, self::REST) ? mb_substr($path, mb_strlen($parent)) : '';
            $target = mb_substr($target, 0, -1).implode('/', array_map(rawurlencode(...), explode('/', $rest)));
        }

        // The parameters of a campaign follow the visitor
        if ($query !== '' && ! str_contains($redirect->source, '?') && ! str_contains($target, '?')) {
            [$page, $anchor] = [...explode('#', $target, 2), ''];
            $target = "$page?$query".($anchor === '' ? '' : "#$anchor");
        }

        return $target;
    }

    /**
     * Whether the visitor would be sent from one address to another without
     * an end.
     */
    public function loops(Redirect $candidate): bool
    {
        $address = str_replace('*', 'x', $candidate->source);

        for ($step = 0; $step < 10; $step++) {
            $redirect = $step === 0 ? $candidate : $this->find($address, $candidate);

            if (! $redirect) {
                return false;
            }

            $target = $this->targetFor($redirect, $address);

            if (! $this->isOnThisSite($target)) {
                return false;
            }

            $address = self::normalize($target);

            if ($this->pageExists($address)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the site has a page at this very address. One whose address
     * depends on a content, such as an article, is not known here.
     */
    public function pageExists(string $address): bool
    {
        if (str_ends_with($address, self::REST)) {
            return false;
        }

        try {
            $path = implode('/', array_map(rawurlencode(...), explode('/', explode('?', $address, 2)[0])));

            return Route::getRoutes()->match(Request::create($path))->parameterNames() === [];
        } catch (HttpExceptionInterface) {
            return false;
        }
    }

    public function isOnThisSite(string $target): bool
    {
        return str_starts_with($target, '/')
            || strcasecmp((string) parse_url($target, PHP_URL_HOST), (string) parse_url(url('/'), PHP_URL_HOST)) === 0;
    }

    public function markUsed(Redirect $redirect): void
    {
        Redirect::whereKey($redirect->id)->toBase()->increment('hits', 1, ['last_used_at' => now()]);
    }

    public function recordMissing(Request $request): void
    {
        $path = self::normalize($request->getPathInfo());

        if (mb_strlen($path) > self::MAX_LENGTH || $this->isNoise($path)) {
            return;
        }

        $visitor = 'creopse-missing-page:'.$request->ip();

        if (RateLimiter::tooManyAttempts($visitor, self::RECORDED_PER_MINUTE)) {
            return;
        }

        RateLimiter::hit($visitor);

        $values = ['last_seen_at' => now(), ...array_filter(['referer' => $this->refererOf($request)])];
        $known = MissingPage::where('path_hash', self::hash($path))->toBase()->increment('hits', 1, $values);

        if ($known) {
            return;
        }

        if (MissingPage::count() >= self::MAX_MISSING_PAGES) {
            MissingPage::where('is_ignored', false)->orderBy('hits')->orderBy('last_seen_at')->first()?->delete();
        }

        MissingPage::create(['path' => $path, 'hits' => 1, ...$values]);
    }

    /**
     * The missing pages that a redirect now takes care of.
     */
    public function forgetCovered(Redirect $redirect): void
    {
        if (! str_ends_with($redirect->source, self::REST)) {
            MissingPage::where('path_hash', self::hash($redirect->source))->delete();

            return;
        }

        $parent = mb_strtolower(mb_substr($redirect->source, 0, -1));

        MissingPage::query()->select(['id', 'path'])->get()
            ->filter(fn (MissingPage $page) => str_starts_with(mb_strtolower($page->path), $parent))
            ->pluck('id')
            ->chunk(500)
            ->each(fn ($ids) => MissingPage::whereKey($ids)->delete());
    }

    /**
     * @return array<int, string> from the most precise to the widest
     */
    private function sourcesFor(string $address): array
    {
        [$path] = explode('?', $address, 2);
        $sources = [$address, $path];
        // An address with thousands of slashes is not one of this site
        $parts = array_slice(explode('/', trim($path, '/')), 0, 30);

        for ($length = count($parts) - 1; $length > 0; $length--) {
            $sources[] = '/'.implode('/', array_slice($parts, 0, $length)).self::REST;
        }

        return array_values(array_unique($sources));
    }

    private function isNoise(string $path): bool
    {
        // The files of an older build, that an open page still asks for
        return str_starts_with($path, '/build/') || preg_match(self::PROBES, $path) === 1;
    }

    /**
     * Without its parameters, which can hold personal data.
     */
    private function refererOf(Request $request): ?string
    {
        $referer = strtok((string) $request->headers->get('referer'), '?#');

        return $referer && Str::isUrl($referer, ['http', 'https']) ? mb_substr($referer, 0, self::MAX_LENGTH) : null;
    }
}
