<?php

namespace Creopse\Creopse\Exceptions;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Http\Middleware\HandleInertiaRequests;
use Creopse\Creopse\Services\SiteLanguages;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (NotFoundHttpException $e, Request $request) {
            if (! Functions::isApiRequest($request)) {
                $siteProps = HandleInertiaRequests::siteProps($request);
                $appInformation = $siteProps['appInformation'];

                $nameItem = $appInformation->firstWhere('key', 'name');
                $name = $nameItem ? $nameItem->value : config('app.name');

                $iconItem = $appInformation->firstWhere('key', 'icon');
                $icon = $iconItem && $iconItem->value ? (Str::isUrl($iconItem->value, ['http', 'https']) ? $iconItem->value : Storage::disk('public')->url($iconItem->value)) : asset('assets/images/creopse/icon.svg');

                return Inertia::render('NotFound', [
                    ...$siteProps,
                    'url' => app(SiteLanguages::class)->url($request),
                    'defaultMeta' => [
                        'title' => Lang::get('Error 404 - Page not found').' - '.$name,
                        'description' => Lang::get('Oops! The page you are looking for does not exist. It might have been moved or deleted.'),
                        'url' => app(SiteLanguages::class)->url($request),
                        'image' => $icon,
                        'favicon' => $icon,
                    ],
                ])->toResponse($request)->setStatusCode(404);
            }
        });
    }
}
