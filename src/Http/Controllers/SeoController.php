<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\MenuItemTargetType;
use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\PageSection;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Services\SiteLanguages;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * What the search engines read to find the pages of the site.
 */
class SeoController extends Controller
{
    /**
     * A sitemap cannot hold more addresses.
     */
    private const MAX_URLS = 50000;

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow:\n\nSitemap: ".url('sitemap.xml')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        $languages = app(SiteLanguages::class);
        $perPage = $languages->enabled() ? count(SiteLanguages::AVAILABLE) : 1;
        $urls = [];

        foreach ($this->urls() as $url => $updatedAt) {
            // The first address wins: the pages of the menus come first
            $urls[$url] ??= $updatedAt;

            if (count($urls) * $perPage >= self::MAX_URLS) {
                break;
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'.($perPage > 1 ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '').">\n";

        foreach ($urls as $url => $updatedAt) {
            $escape = fn (string $address) => htmlspecialchars($address, ENT_XML1 | ENT_QUOTES);
            $addresses = $perPage > 1 ? array_map($escape, $languages->alternates($url)) : [$escape($url)];
            // Each address names them all, itself included
            $links = $perPage > 1
                ? implode('', array_map(fn ($address, $language) => "<xhtml:link rel=\"alternate\" hreflang=\"{$language}\" href=\"{$address}\"/>", $addresses, array_keys($addresses)))
                : '';

            foreach ($addresses as $address) {
                $xml .= "<url><loc>{$address}</loc>".($updatedAt ? "<lastmod>{$updatedAt}</lastmod>" : '')."{$links}</url>\n";
            }
        }

        return response($xml.'</urlset>')->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * @return iterable<string, string|null>
     */
    private function urls(): iterable
    {
        yield from $this->pageUrls();

        $contents = [];

        foreach (Permalink::whereNotNull('page_id')
            ->with(['page' => fn ($query) => $query->without('sections')->select(['id', 'seo'])])
            ->orderBy('id')
            ->get() as $permalink) {
            if ($permalink->page?->isHiddenFromSearch()) {
                continue;
            }

            // Several permalinks can lead to the same contents: list one
            $content = $permalink->content_type.'/'.$permalink->content_id;

            if (! isset($contents[$content])) {
                $contents[$content] = true;
                yield from $this->contentUrls($permalink);
            }
        }
    }

    /**
     * The pages the menus lead to.
     *
     * @return iterable<string, string|null>
     */
    private function pageUrls(): iterable
    {
        $items = MenuItem::query()
            ->where('target_type', MenuItemTargetType::PAGE_LINK->value)
            ->where('is_active', true)
            ->whereNotNull('page_id')
            ->with(['page' => fn ($query) => $query->without('sections')->select(['id', 'seo', 'updated_at'])])
            ->orderBy('id')
            ->get();

        // Editing a section does not change the date of its page
        $sections = PageSection::query()
            ->whereIn('page_id', $items->pluck('page_id'))
            ->groupBy('page_id')
            ->selectRaw('page_id, max(updated_at) as edited_at')
            ->toBase()
            ->pluck('edited_at', 'page_id');

        foreach ($items as $item) {
            // Not an address of its own: a place in a page, or a parameter
            if (! $item->path || strpbrk($item->path, '#?{') !== false) {
                continue;
            }

            // Listed, it would be asked for and then refused
            if ($item->page?->isHiddenFromSearch()) {
                continue;
            }

            $dates = array_filter([$item->page?->updated_at, $sections[$item->page_id] ?? null]);

            yield url($item->path) => $dates ? $this->date(max(array_map(Carbon::parse(...), $dates))) : null;
        }
    }

    /**
     * @return iterable<string, string|null>
     */
    private function contentUrls(Permalink $permalink): iterable
    {
        $query = match ($permalink->content_type) {
            PermalinkContentType::NEWS_ARTICLE->value => NewsArticle::published(),
            PermalinkContentType::NEWS_CATEGORY->value => NewsCategory::where('is_active', true),
            // The page of an unused tag is empty
            PermalinkContentType::NEWS_TAG->value => NewsTag::where('is_active', true)
                ->whereIn('id', fn ($used) => $used->select('news_tag_id')->from('news_article_news_tag')),
            PermalinkContentType::CONTENT_MODEL->value => ContentModelItem::where('is_active', true)
                ->when($permalink->content_id, fn (Builder $items, $id) => $items->where('content_model_id', $id)),
            default => null,
        };

        /** @var Model $content */
        foreach ($query?->setEagerLoads([])->lazyById() ?? [] as $content) {
            if ($url = $permalink->urlOf($content)) {
                yield $url => $this->date($content->getAttribute('updated_at'));
            }
        }
    }

    private function date(?DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }
}
