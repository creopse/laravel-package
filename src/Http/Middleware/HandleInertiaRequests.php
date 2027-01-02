<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Http\Resources\Ads\AdIdentifierResource;
use Creopse\Creopse\Http\Resources\Ads\AdResource;
use Creopse\Creopse\Http\Resources\Content\ContentModelResource;
use Creopse\Creopse\Http\Resources\Content\MenuItemGroupResource;
use Creopse\Creopse\Http\Resources\Content\MenuLocationResource;
use Creopse\Creopse\Http\Resources\Content\MenuResource;
use Creopse\Creopse\Http\Resources\Content\PageDataResource;
use Creopse\Creopse\Http\Resources\Content\PermalinkResource;
use Creopse\Creopse\Http\Resources\Content\SectionResource;
use Creopse\Creopse\Http\Resources\UserResource;
use Creopse\Creopse\Models\Ad;
use Creopse\Creopse\Models\AdIdentifier;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\MenuItemGroup;
use Creopse\Creopse\Models\MenuLocation;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Models\VideoSetting;
use Creopse\Creopse\Services\ImageAlts;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    private const NOINDEX = 'creopse.noindex';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * The first page is a view, which has its alternative texts from the
     * service provider. The next ones are read as JSON.
     *
     * A page hidden from the search engines says it in a header: the templates
     * have nothing to do.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($response instanceof JsonResponse && $response->headers->has(Header::INERTIA)) {
            $response->setContent(app(ImageAlts::class)->addToJson((string) $response->getContent(), $request));
        }

        if ($request->attributes->get(self::NOINDEX)) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    /**
     * The page is loaded again at the address the visitor sees.
     */
    public function onVersionChange(Request $request, Response $response): Response
    {
        $response = parent::onVersionChange($request, $response);
        $address = $response->headers->get(Header::LOCATION);

        if ($address !== null && app(SiteLanguages::class)->isInAddress()) {
            $response->headers->set(Header::LOCATION, app(SiteLanguages::class)->localize($address));
        }

        return $response;
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $pageData = null;
        $sectionData = null;

        $currentPath = $request->route()->uri() === '/' ? $request->route()->uri() : '/'.$request->route()->uri();

        if ($currentPath === '/editor-page/s/{slug}' && $request->route('slug')) {

            $pageData = new PageDataResource(Page::where('slug', $request->route('slug'))->first());
        } else {

            $menuItem = MenuItem::with('page')->where('path', $currentPath)->first();

            if ($menuItem) {
                $pageData = $menuItem->page ? new PageDataResource($menuItem->page) : null;

                if ($menuItem->section_key && $pageData) {
                    $keyParts = explode('__', $menuItem->section_key);
                    $slug = $keyParts[0];
                    $linkId = $keyParts[1] ?? null;

                    $section = $pageData->sections
                        ->where('slug', $slug)
                        ->where('pivot.link_id', $linkId)
                        ->first();

                    $sectionData = $section ? new SectionResource($section) : null;
                }
            } else {
                $prefix = str_replace('/{id}', '', $currentPath);

                $permalink = Permalink::with('page')->where('path_prefix', $prefix)->first();

                $pageData = $permalink && $permalink->page ? new PageDataResource($permalink->page) : null;
            }
        }

        // Load extra information

        $siteProps = self::siteProps($request);
        $appInformation = $siteProps['appInformation'];

        $nameItem = $appInformation->firstWhere('key', 'name');
        $name = $nameItem ? $nameItem->value : config('app.name');

        $iconItem = $appInformation->firstWhere('key', 'icon');
        $icon = $iconItem && $iconItem->value ? (Str::isUrl($iconItem->value, ['http', 'https']) ? $iconItem->value : Storage::disk('public')->url($iconItem->value)) : asset('assets/images/creopse/icon.svg');

        $descriptionItem = $appInformation->firstWhere('key', 'description');
        $description = $descriptionItem && $descriptionItem->value ? Functions::trans($descriptionItem->value) : '';

        $title = isset($menuItem) ? (Functions::trans($menuItem->title).' - '.$name) : $name;

        // What the page says of itself comes first. An address that leads to one
        // section of the page keeps its own title.
        $page = $pageData?->resource;
        $request->attributes->set(self::NOINDEX, (bool) $page?->isHiddenFromSearch());
        $seoTitle = isset($menuItem->section_key) ? '' : $page?->seoText('title');

        return array_merge(parent::share($request), [
            ...$siteProps,
            'pageData' => $pageData,
            'sectionData' => $sectionData,
            'defaultMeta' => [
                'title' => $seoTitle ?: $title,
                'description' => $page?->seoText('description') ?: $description,
                'url' => app(SiteLanguages::class)->url($request),
                'image' => $page?->seoImageUrl() ?: $icon,
                'favicon' => $icon,
            ],
        ]);
    }

    /**
     * What every page of the site needs, whatever its route: a page that has
     * none, such as the one of an unknown address, gives them itself.
     *
     * @return array<string, mixed>
     */
    public static function siteProps(Request $request): array
    {
        $channelIdItem = VideoSetting::where('key', 'youtubeChannelId')->first();

        return [
            'config' => [
                'app' => [
                    'name' => config('app.name'),
                    'env' => config('app.env'),
                    'locale' => config('app.locale'),
                    'fallbackLocale' => config('app.fallback_locale'),
                    'url' => config('app.url'),
                    'apiUrl' => config('app.url').'/api',
                ],
                'frontend' => [
                    'storageEncryptionKey' => config('frontend.storage_encryption_key'),
                    'langKey' => config('frontend.lang_key'),
                    'progressColor' => config('frontend.progress_color'),
                ],
            ],
            'siteLanguages' => app(SiteLanguages::class)->toProps(),
            'appLocale' => app()->getLocale(),
            'appFallbackLocale' => app()->getFallbackLocale(),
            'userData' => $request->user() instanceof User ? new UserResource($request->user()->load(['profile', 'roles', 'permissions'])) : null,
            'appInformation' => AppInformation::all(),
            'isUserLoggedIn' => $request->user() !== null,
            'adIdentifiers' => AdIdentifierResource::collection(
                AdIdentifier::all()
            ),
            'ads' => AdResource::collection(
                Ad::all()
            ),
            'menus' => MenuResource::collection(
                Menu::all()->load(['items'])
                    ->tap(fn ($menus) => MenuItem::loadContentsFor($menus->flatMap->items, $request->user('sanctum')))
            ),
            'menuLocations' => MenuLocationResource::collection(
                MenuLocation::all()
            ),
            'menuItemGroups' => MenuItemGroupResource::collection(
                MenuItemGroup::all()
            ),
            'contentModels' => ContentModelResource::collection(
                ContentModel::all()
            ),
            'permalinks' => PermalinkResource::collection(
                Permalink::with(['content' => function (MorphTo $morphTo) {
                    $morphTo->constrain([
                        ContentModel::class => fn ($q) => $q->select(['id', 'slug', 'name', 'title']),
                    ]);
                }])->get()
            ),
            'youtubeChannelId' => $channelIdItem ? $channelIdItem->value : null,
        ];
    }
}
