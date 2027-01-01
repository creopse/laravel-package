<?php

namespace Creopse\Creopse\Http\Controllers;

use Carbon\Carbon;
use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermalinkContentType;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Http\Resources\Content\ContentModelItemResource;
use Creopse\Creopse\Http\Resources\News\ArticleCollection;
use Creopse\Creopse\Http\Resources\News\ArticleResource;
use Creopse\Creopse\Http\Resources\News\CategoryResource;
use Creopse\Creopse\Http\Resources\News\TagResource;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\ContentModelItem;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsCategory;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class DynamicPageController extends Controller
{
    public function getEditorPage(Request $request, string $slug)
    {
        if (! Auth::check()) {
            return $this->return404($request);
        }

        return Inertia::render('Container', [
            'user' => $request->user(),
            'pageSlug' => $slug,
            'editor' => true,
        ]);
    }

    public function getPage(Request $request)
    {
        $currentPath = $request->route()->uri() === '/' ? $request->route()->uri() : '/'.$request->route()->uri();

        $menuItem = MenuItem::where('path', $currentPath)->first();

        if ($menuItem) {
            return Inertia::render('Container', []);
        }

        return $this->return404($request);
    }

    public function getContentPage(Request $request, mixed $id)
    {
        $currentPath = $request->route()->uri() === '/' ? $request->route()->uri() : '/'.$request->route()->uri();

        $prefix = str_replace('/{id}', '', $currentPath);

        $permalink = Permalink::where('path_prefix', $prefix)->first();

        if ($permalink && ! is_null($permalink->page_id)) {
            $appNameItem = AppInformation::where('key', 'name')->first();
            $appName = $appNameItem ? $appNameItem->value : config('app.name');

            switch ($permalink->content_type) {
                case PermalinkContentType::NEWS_ARTICLE->value:
                    $newsArticle = NewsArticle::published()->where($permalink->content_param, $id)->first();

                    if ($newsArticle) {
                        return Inertia::render('Container', [
                            'article' => new ArticleResource(
                                $newsArticle
                                    ->load(['categories', 'tags', 'comments'])
                                    ->loadCount(['categories', 'tags', 'comments'])
                            ),
                            'meta' => [
                                'title' => Functions::trans($newsArticle->title).' - '.$appName,
                                'description' => $this->getDescription($newsArticle->summary, $newsArticle->content),
                                'url' => app(SiteLanguages::class)->url($request),
                                'type' => 'article',
                                'headline' => Functions::trans($newsArticle->title),
                                'author' => trim((string) $newsArticle->author?->fullname) ?: null,
                                'publishedAt' => Carbon::parse($newsArticle->published_at ?? $newsArticle->created_at)->toIso8601String(),
                                'updatedAt' => $newsArticle->updated_at?->toIso8601String(),
                                // Without an image of its own, the one of the page or of the site
                                ...array_filter(['image' => Functions::replaceEmptySpaces($newsArticle->featured_image_url ?? '')]),
                            ],
                        ]);
                    } else {
                        return $this->return404($request);
                    }

                case PermalinkContentType::NEWS_CATEGORY->value:
                    $newsCategory = NewsCategory::where($permalink->content_param, $id)->first();

                    if ($newsCategory) {
                        $newsCategoryResource = new CategoryResource($newsCategory);

                        $newsCategories = $newsCategoryResource->subCategories->pluck('id');
                        $newsCategories->push($newsCategory->id);

                        $newsArticles = NewsArticle::where('status', NewsArticleStatus::PUBLISHED->value)
                            ->where('published_at', '<=', Carbon::now())
                            ->whereHas('categories', function ($query) use ($newsCategories) {
                                $query->whereIn('id', $newsCategories);
                            })
                            ->orderBy('published_at', 'desc');

                        $newsArticles->with('categories');

                        $newsArticles = $newsArticles->paginate(12);

                        return Inertia::render('Container', [
                            'category' => new CategoryResource(
                                $newsCategory
                            ),
                            'paginatedArticles' => new ArticleCollection($newsArticles),
                            'meta' => [
                                'title' => Functions::trans($newsCategory->name).' - '.Lang::get('Category').' - '.$appName,
                                'description' => $this->getDescription($newsCategory->description),
                                'url' => $this->getListUrl($request),
                            ],
                        ]);
                    } else {
                        return $this->return404($request);
                    }

                case PermalinkContentType::NEWS_TAG->value:
                    $newsTag = NewsTag::where($permalink->content_param, $id)->first();

                    if ($newsTag) {
                        $newsArticles = NewsArticle::where('status', NewsArticleStatus::PUBLISHED->value)
                            ->where('published_at', '<=', Carbon::now())
                            ->whereHas('tags', function ($query) use ($newsTag) {
                                $query->where('id', $newsTag->id);
                            })
                            ->orderBy('published_at', 'desc');

                        $newsArticles->with('tags');

                        $newsArticles = $newsArticles->paginate(12);

                        return Inertia::render('Container', [
                            'tag' => new TagResource(
                                $newsTag
                            ),
                            'paginatedArticles' => new ArticleCollection($newsArticles),
                            'meta' => [
                                'title' => Functions::trans($newsTag->name).' - '.Lang::get('News Tag').' - '.$appName,
                                'description' => $this->getDescription($newsTag->description),
                                'url' => $this->getListUrl($request),
                            ],
                        ]);
                    } else {
                        return $this->return404($request);
                    }

                case PermalinkContentType::CONTENT_MODEL->value:
                    $query = ContentModelItem::where('is_active', true)
                        ->when($permalink->content_id, fn ($q, $contentModelId) => $q->where('content_model_id', $contentModelId));

                    $contentModelItem = $permalink->content_param === 'id'
                        ? $query->where($permalink->content_param, $id)->first()
                        : $query->where("content_model_data->index->{$permalink->content_param}", $id)->first();

                    if ($contentModelItem) {
                        return Inertia::render('Container', [
                            'contentModelItem' => new ContentModelItemResource(
                                $contentModelItem
                            ),
                            'meta' => [
                                'title' => implode(' - ', array_filter([$this->getContentItemTitle($contentModelItem), $appName])),
                                'url' => app(SiteLanguages::class)->url($request),
                            ],
                        ]);
                    } else {
                        return $this->return404($request);
                    }

                default:
                    return $this->return404($request);
            }
        }

        return $this->return404($request);
    }

    /**
     * The first of these translated texts that is not empty, short and
     * without tags, as the search engines show it.
     */
    private function getDescription(?string ...$texts): string
    {
        foreach ($texts as $text) {
            // A space first, or the words of two paragraphs would stick
            $plain = html_entity_decode(strip_tags(str_replace('<', ' <', Functions::trans($text))), ENT_QUOTES | ENT_HTML5);
            $plain = Str::squish($plain);

            if ($plain !== '') {
                return Str::limit($plain, 200, '…', preserveWords: true);
            }
        }

        return '';
    }

    /**
     * Each page of a list has its own articles, so its own address.
     */
    private function getListUrl(Request $request): string
    {
        $page = Paginator::resolveCurrentPage();

        return app(SiteLanguages::class)->url($request).($page > 1 ? "?page={$page}" : '');
    }

    /**
     * Get the title of a content item in the current locale: the field chosen as
     * title in its content model, otherwise the title of the item itself.
     */
    private function getContentItemTitle(ContentModelItem $item): string
    {
        $titleFieldName = $item->contentModel?->title_field_name;
        $index = $item->content_model_data['index'] ?? null;

        $candidates = [
            $titleFieldName && is_array($index) ? ($index[$titleFieldName] ?? null) : null,
            $item->title,
        ];

        foreach ($candidates as $candidate) {
            // Translated values are stored as JSON, the others as plain text
            if (is_string($candidate)) {
                $title = trim(is_array(json_decode($candidate, true)) ? Functions::trans($candidate) : $candidate);

                if ($title !== '') {
                    return $title;
                }
            }
        }

        return '';
    }

    private function return404(Request $request)
    {
        $appInformation = AppInformation::all();

        $nameItem = $appInformation->firstWhere('key', 'name');
        $name = $nameItem ? $nameItem->value : config('app.name');

        $iconItem = $appInformation->firstWhere('key', 'icon');
        $icon = $iconItem && $iconItem->value ? (Str::isUrl($iconItem->value, ['http', 'https']) ? $iconItem->value : Storage::disk('public')->url($iconItem->value)) : asset('assets/images/creopse/icon.svg');

        return Inertia::render('NotFound', [
            'meta' => [
                'title' => Lang::get('Error 404 - Page not found').' - '.$name,
                'description' => Lang::get('Oops! The page you are looking for does not exist. It might have been moved or deleted.'),
                'url' => app(SiteLanguages::class)->url($request),
                'image' => $icon,
                'favicon' => $icon,
            ],
        ])->toResponse($request)->setStatusCode(404);
    }
}
