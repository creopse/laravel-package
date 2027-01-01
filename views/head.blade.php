{{--
    What the search engines and the social networks read. Included by the
    `app.blade.php` of each site, so that a new version of Creopse improves it
    without any change in the site.
--}}
@php
    $props = $page['props'] ?? [];
    // An empty value of the page leaves room to the one of the site
    $meta = fn (string $key) => data_get($props, "meta.{$key}") ?: data_get($props, "defaultMeta.{$key}");
    $url = $meta('url');
    $title = $meta('title');
    $description = $meta('description');
    $image = $meta('image');
    $imageAlt = collect(data_get($props, 'imageAlts'))
        ->first(fn ($alt, $path) => str_ends_with((string) $image, '/'.$path));
    $imageAlt = $imageAlt ? \Creopse\Creopse\Helpers\Functions::trans($imageAlt) : null;
    $isArticle = $meta('type') === 'article';

    $information = data_get($props, 'appInformation');
    $siteName = data_get(collect($information)->firstWhere('key', 'name'), 'value') ?: config('app.name');

    $publisher = array_filter(['@type' => 'Organization', 'name' => $siteName, 'url' => url('/'), 'logo' => data_get($props, 'defaultMeta.favicon')]);

    $structuredData = match (true) {
        $isArticle => array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $meta('headline') ?: $title,
            'description' => $description,
            'image' => $image,
            'datePublished' => $meta('publishedAt'),
            'dateModified' => $meta('updatedAt'),
            'author' => $meta('author') ? ['@type' => 'Person', 'name' => $meta('author')] : $publisher,
            'publisher' => $publisher,
            'mainEntityOfPage' => $url,
        ]),
        $url && rtrim($url, '/') === rtrim(url('/'), '/') => [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $siteName,
            'url' => url('/'),
            'publisher' => $publisher,
        ],
        default => null,
    };
@endphp
@if($languages = data_get($props, 'siteLanguages'))
{{-- Before the scripts of the site, which read it: the address says the language --}}
<script>try { localStorage.setItem({!! json_encode(data_get($props, 'config.frontend.langKey'), JSON_HEX_TAG) !!}, {!! json_encode(data_get($languages, 'current'), JSON_HEX_TAG) !!}) } catch (e) {}</script>
@endif
@if($title)
<link rel="icon" type="image/png" href="{{ $meta('favicon') }}" />

<meta name="description" content="{{ $description }}" />
<link rel="canonical" href="{{ $url }}" />
@if($languages && ($page['component'] ?? null) !== 'NotFound')
@foreach(app(\Creopse\Creopse\Services\SiteLanguages::class)->alternates($url) as $language => $address)
<link rel="alternate" hreflang="{{ $language }}" href="{{ $address }}" />
@if($language === data_get($languages, 'default'))
<link rel="alternate" hreflang="x-default" href="{{ $address }}" />
@endif
@endforeach
@endif
@if(data_get($props, 'editor'))
<meta name="robots" content="noindex" />
@endif

<meta property="og:site_name" content="{{ $siteName }}" />
<meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}" />
<meta property="og:title" content="{{ $title }}" />
<meta property="og:description" content="{{ $description }}" />
<meta property="og:image" content="{{ $image }}" />
@if($imageAlt)
<meta property="og:image:alt" content="{{ $imageAlt }}" />
@endif
<meta property="og:url" content="{{ $url }}" />
<meta property="og:type" content="{{ $isArticle ? 'article' : 'website' }}" />
@if($isArticle)
<meta property="article:published_time" content="{{ $meta('publishedAt') }}" />
<meta property="article:modified_time" content="{{ $meta('updatedAt') }}" />
@endif

<meta name="twitter:title" content="{{ $title }}" />
<meta name="twitter:description" content="{{ $description }}" />
<meta name="twitter:image" content="{{ $image }}" />
<meta name="twitter:card" content="summary_large_image" />
@endif
@if($structuredData)
{{-- The hexadecimal form keeps a text from closing the tag --}}
<script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
