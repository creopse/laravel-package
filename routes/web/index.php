<?php

use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\VerifyCsrfToken;
use Creopse\Creopse\Enums\MenuItemTargetType;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Http\Controllers\Auth\EmailVerificationController;
use Creopse\Creopse\Http\Controllers\Auth\PasswordResetController;
use Creopse\Creopse\Http\Controllers\DynamicPageController;
use Creopse\Creopse\Http\Controllers\SeoController;
use Creopse\Creopse\Http\Middleware\CaptureSessionMetadata;
use Creopse\Creopse\Http\Middleware\CompressResponse;
use Creopse\Creopse\Http\Middleware\LogSessionHistory;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\Menu;
use Creopse\Creopse\Models\Permalink;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

$creopseRouteExcludedMiddleware = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    VerifyCsrfToken::class,
    SubstituteBindings::class,
    LogSessionHistory::class,
    CaptureSessionMetadata::class,
    CompressResponse::class,
    HandleInertiaRequests::class,
    Creopse\Creopse\Http\Middleware\HandleInertiaRequests::class,
];

try {
    DB::connection()->getPdo();
    if (Schema::hasTable('menus')) {
        $menus = Menu::all()->load(['items']);

        foreach ($menus as $menu) {
            foreach ($menu->items as $menuItem) {
                if (
                    $menuItem->target_type === MenuItemTargetType::PAGE_LINK->value &&
                    $menuItem->path && ! Route::has(Functions::generateRouteNameFromPath($menuItem->path)) && $menuItem->is_active
                ) {
                    Route::get($menuItem->path, [DynamicPageController::class, 'getPage'])->name(Functions::generateRouteNameFromPath($menuItem->path));
                }
            }
        }
    }
    if (Schema::hasTable('permalinks')) {
        $permalinks = Permalink::all();

        foreach ($permalinks as $permalink) {
            if ($permalink->path_prefix && ! Route::has(Functions::generateRouteNameFromPath($permalink->path_prefix))) {
                Route::get(rtrim($permalink->path_prefix, '/').'/{id}', [DynamicPageController::class, 'getContentPage'])
                    ->name(Functions::generateRouteNameFromPath($permalink->path_prefix));
            }
        }
    }
    if (Schema::hasTable('app_settings')) {
        $basePathItem = AppSetting::where('key', 'basePath')->first();
        $basePath = $basePathItem && ! empty($basePathItem->value) ? $basePathItem->value : 'creopse';

        Route::get('/'.$basePath.'/{any?}', function () {
            return file_get_contents(public_path('creopse/index.html'));
        })->withoutMiddleware($creopseRouteExcludedMiddleware)->where('any', '.*');
    }
} catch (Exception $e) {
    Route::get('/creopse/{any?}', function () {
        return file_get_contents(public_path('creopse/index.html'));
    })->withoutMiddleware($creopseRouteExcludedMiddleware)->where('any', '.*');
}

Route::get('/editor-page/s/{slug}', [DynamicPageController::class, 'getEditorPage'])
    ->middleware('auth:admin')->name('editor-page');

// The link in the verification email is signed. Without checking it, the
// id and sha1(email) in the URL were enough to verify any address - one
// the caller doesn't own included.
// Open to whoever is signed in too: most people click it right after they
// signed up, and the "guest" middleware sent them home with nothing verified.
Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verifyManually'])
    ->middleware('signed')->name('verification.verify');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
    ->name('password.reset');

Route::post('/reset-password', [PasswordResetController::class, 'submitResetForm'])
    ->middleware('throttle:5,1,password-reset-form')->name('password.update');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])
    ->withoutMiddleware($creopseRouteExcludedMiddleware)->name('sitemap');

Route::get('/robots.txt', [SeoController::class, 'robots'])
    ->withoutMiddleware($creopseRouteExcludedMiddleware)->name('robots');

Route::feeds();
