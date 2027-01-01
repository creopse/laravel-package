<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * One address per language, when the site asks for it: the default language
 * keeps the addresses of the site ("/about"), the others put their code first
 * ("/en/about").
 *
 * The routes, the menus and the permalinks only know "/about". The language is
 * taken out of the address before they are read, and put back in the links.
 */
class SiteLanguages
{
    /** The languages in which the contents are written */
    public const AVAILABLE = ['fr', 'en'];

    /** What is not a page of the site, and has no language */
    private const NOT_PAGES = ['api', 'creopse', 'editor-page', 'storage', 'build', 'sitemap.xml', 'robots.txt'];

    /**
     * @var array{enabled: bool, default: string, basePath: string}|null
     */
    private ?array $settings = null;

    /** The language of the page being shown, null outside of the pages */
    private ?string $current = null;

    public function enabled(): bool
    {
        return $this->settings()['enabled'];
    }

    public function default(): string
    {
        return $this->settings()['default'];
    }

    public function current(): ?string
    {
        return $this->current;
    }

    /**
     * Whether the language of the page is written in its address.
     */
    public function isInAddress(): bool
    {
        return $this->current !== null && $this->current !== $this->default();
    }

    public function show(?string $language): void
    {
        $this->current = $language;

        if ($language !== null) {
            app()->setLocale($language);
        }
    }

    /**
     * Whether an address, without its language, can be that of a page.
     */
    public function isPage(string $path): bool
    {
        $first = strtolower(explode('/', trim($path, '/'))[0]);

        return ! in_array($first, [...self::NOT_PAGES, strtolower($this->settings()['basePath'])], true);
    }

    /**
     * The path or the full address of a page of the site, in the language of
     * the page being shown, or in another one.
     */
    public function localize(string $address, ?string $language = null): string
    {
        $language ??= $this->current;
        $root = str_starts_with($address, '/') ? '' : request()->root();

        if ($language === null || ! str_starts_with($address, $root)) {
            return $address;
        }

        $path = substr($address, strlen($root));

        if ($path !== '' && ! in_array($path[0], ['/', '?', '#'], true)) {
            return $address;
        }

        // In another language already
        $path = (string) preg_replace('~^/('.implode('|', self::AVAILABLE).')(?=[/?#]|$)~', '', $path);

        if ($language !== $this->default()) {
            $path = "/{$language}".($path === '/' ? '' : (string) preg_replace('~^/(?=[?#])~', '', $path));
        }

        // The home page on its own, or with an anchor
        return $root.($root === '' && ! str_starts_with($path, '/') ? '/' : '').$path;
    }

    /**
     * The address of the page being shown, as the visitor sees it.
     */
    public function url(Request $request): string
    {
        return $this->isInAddress() ? $this->localize($request->url()) : $request->url();
    }

    /**
     * The address of a page in each language.
     *
     * @return array<string, string>
     */
    public function alternates(string $url): array
    {
        return collect(self::AVAILABLE)->mapWithKeys(fn (string $language) => [$language => $this->localize($url, $language)])->all();
    }

    /**
     * What the site needs to follow the language of the address.
     *
     * @return array{current: string, default: string, available: array<int, string>}|null
     */
    public function toProps(): ?array
    {
        return $this->current === null ? null : [
            'current' => $this->current,
            'default' => $this->default(),
            'available' => self::AVAILABLE,
        ];
    }

    /**
     * @return array{enabled: bool, default: string, basePath: string}
     */
    private function settings(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        try {
            $values = AppSetting::whereIn('key', [AppSetting::LANGUAGE_ADDRESSES, AppSetting::DEFAULT_LANGUAGE, 'basePath'])->pluck('value', 'key');
        } catch (Throwable) {
            // The site is not installed yet
            $values = collect();
        }

        $default = collect([$values[AppSetting::DEFAULT_LANGUAGE] ?? null, Str::before((string) config('app.locale'), '_')])
            ->first(fn (?string $language) => in_array($language, self::AVAILABLE, true));

        return $this->settings = [
            'enabled' => in_array($values[AppSetting::LANGUAGE_ADDRESSES] ?? null, ['1', 'true'], true),
            'default' => $default ?? self::AVAILABLE[0],
            'basePath' => ($values['basePath'] ?? null) ?: 'creopse',
        ];
    }
}
