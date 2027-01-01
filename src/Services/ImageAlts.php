<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\MediaFile;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Request;

/**
 * Gives the sites the alternative texts of the images that a page shows.
 *
 * A content only holds the path of an image. They are looked for in all that the
 * page receives: the plugins and the site itself have nothing to do for theirs.
 */
class ImageAlts
{
    public const PROP = 'imageAlts';

    /**
     * @param  array<string, mixed>  $page  What Inertia sends to the browser
     * @return array<string, mixed>
     */
    public function addTo(array $page): array
    {
        $alts = $this->in((string) json_encode($page['props'] ?? []));

        if ($alts !== []) {
            $page['props'][self::PROP] = $alts;
        }

        return $page;
    }

    /**
     * The same for a page asked by the site itself, already written as JSON.
     */
    public function addToJson(string $json, Request $request): string
    {
        $alts = $this->in($json);
        $page = $alts === [] ? null : json_decode($json);

        if (! isset($page->props) || ! is_object($page->props)) {
            return $json;
        }

        $page->props->{self::PROP} = $alts;

        // Only some of the props were asked: the site keeps the texts it has
        if ($request->headers->has(Header::PARTIAL_COMPONENT)) {
            $page->mergeProps = [...($page->mergeProps ?? []), self::PROP];
        }

        return json_encode($page) ?: $json;
    }

    /**
     * @return array<string, string> by path, one text per language
     */
    private function in(string $json): array
    {
        // Most sites have none at first: nothing to look for
        if (! MediaFile::whereNotNull('alt')->exists()) {
            return [];
        }

        // The end of a line is written "\n" and would stick to the path
        preg_match_all('~[\w.\-/\\\\]++~', (string) preg_replace('~\\\\[nrt]~', ' ', $json), $words);
        $paths = [];

        foreach (array_unique($words[0]) as $word) {
            // A translated content is JSON in JSON: its slashes and quotes are escaped twice
            $path = str_replace('\\', '', $word);

            if (preg_match('~\.(jpe?g|png|gif|webp|svg|avif|bmp)$~i', $path)) {
                $storage = strrpos($path, 'storage/');

                $paths[] = ltrim($storage === false ? $path : substr($path, $storage + 8), '/');
            }
        }

        $alts = [];

        foreach (array_chunk(array_unique($paths), 500) as $chunk) {
            $alts += MediaFile::whereIn('path', $chunk)->whereNotNull('alt')->pluck('alt', 'path')->all();
        }

        return $alts;
    }
}
