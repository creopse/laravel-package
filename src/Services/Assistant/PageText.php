<?php

namespace Creopse\Creopse\Services\Assistant;

use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\PageSection;
use Illuminate\Support\Str;

/**
 * The texts that a page shows, without their layout: what its title and its
 * description for the search engines are written from.
 */
class PageText
{
    // Enough to know what a page is about
    private const MAX_LENGTH = 15000;

    public static function of(Page $page, string $language): string
    {
        $texts = [$page->title, $page->content];

        foreach (self::sections($page) as $pivot) {
            $texts[] = ($pivot->source() ?? $pivot)->data;
        }

        $lines = [];

        foreach ($texts as $text) {
            self::collect($lines, $text, $language);
        }

        return Str::limit(implode("\n", array_unique($lines)), self::MAX_LENGTH);
    }

    /**
     * Those that the site shows, in their order.
     *
     * @return list<PageSection>
     */
    private static function sections(Page $page): array
    {
        $order = array_flip(array_values($page->sections_order ?? []));
        $hidden = array_values($page->sections_disabled ?? []);

        return PageSection::loadSourcesOf($page->sections)->toBase()
            ->mapWithKeys(fn ($section) => ["{$section->slug}__{$section->pivot->link_id}" => $section->pivot])
            ->except($hidden)
            ->sortBy(fn (PageSection $pivot, string $name) => $order[$name] ?? PHP_INT_MAX)
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $lines
     */
    private static function collect(array &$lines, mixed $value, string $language): void
    {
        if (is_string($value) && preg_match('/^\s*[\[{]/', $value) && is_array($decoded = json_decode($value, true))) {
            // A text in several languages, or data kept as a text
            $isTranslated = array_intersect(array_keys($decoded), ['fr', 'en']) !== [];
            $value = $isTranslated ? ($decoded[$language] ?? '') : $decoded;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                self::collect($lines, $item, $language);
            }

            return;
        }

        if (! is_string($value)) {
            return;
        }

        $text = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $value)), ENT_QUOTES));

        // Neither an address, the path of a file, a color nor the name of an icon
        if (preg_match('/\p{L}{2,}\s+\S/u', $text) && ! preg_match('#^(https?://|/)\S*$#', $text)) {
            $lines[] = $text;
        }
    }
}
