<?php

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Http\Controllers\Content\ContentDraftController;
use Creopse\Creopse\Http\Controllers\Content\ContentModelController;
use Creopse\Creopse\Http\Controllers\Content\ContentModelItemController;
use Creopse\Creopse\Http\Controllers\Content\ContentVersionController;
use Creopse\Creopse\Http\Controllers\Content\FormController;
use Creopse\Creopse\Http\Controllers\Content\FormMessageController;
use Creopse\Creopse\Http\Controllers\Content\MenuController;
use Creopse\Creopse\Http\Controllers\Content\MenuItemController;
use Creopse\Creopse\Http\Controllers\Content\MenuItemGroupController;
use Creopse\Creopse\Http\Controllers\Content\MenuItemTypeController;
use Creopse\Creopse\Http\Controllers\Content\MenuLocationController;
use Creopse\Creopse\Http\Controllers\Content\MenuSettingController;
use Creopse\Creopse\Http\Controllers\Content\PageController;
use Creopse\Creopse\Http\Controllers\Content\PermalinkController;
use Creopse\Creopse\Http\Controllers\Content\SectionController;
use Creopse\Creopse\Http\Controllers\Content\SiteFormController;
use Creopse\Creopse\Http\Controllers\MissingPageController;
use Creopse\Creopse\Http\Controllers\RedirectController;
use Creopse\Creopse\Services\ContentHistory;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Content Routes
|--------------------------------------------------------------------------
*/

// SEC: these writes used to only require auth:sanctum - any authenticated
// account, including a self-registered one with zero permissions, could
// reach them.
Route::middleware(['auth:sanctum', 'permission:'.PermissionList::MANAGE_CONTENT->value])->group(function () {
    Route::put('pages/position', [PageController::class, 'updatePosition'])->name('pages.update.position');

    Route::apiResource('pages', PageController::class)->except(['index', 'show']);

    Route::apiResource('menus', MenuController::class)->except(['index', 'show']);

    Route::put('menu/items/position', [MenuItemController::class, 'updatePosition'])->name('menu.update.items.position');

    Route::apiResource('menu/items', MenuItemController::class)->except(['index', 'show'])->parameters(['items' => 'menuItem'])->names('menu.items');

    Route::apiResource('menu-settings', MenuSettingController::class)->except(['index', 'show']);

    Route::apiResource('menu-locations', MenuLocationController::class)->except(['index', 'show']);

    Route::apiResource('menu-item-groups', MenuItemGroupController::class)->except(['index', 'show']);

    Route::apiResource('menu-item-types', MenuItemTypeController::class)->except(['index', 'show']);

    Route::apiResource('sections', SectionController::class)->except(['index', 'show']);

    Route::apiResource('forms', FormController::class)->except(['index', 'show']);

    Route::apiResource('permalinks', PermalinkController::class)->except(['index', 'show']);

    Route::apiResource('content-models', ContentModelController::class)->except(['index', 'show']);

    Route::apiResource('content-model/items', ContentModelItemController::class)->except(['index', 'show'])->parameters(['items' => 'contentModelItem'])->names('content-model.items');

    Route::put('content-model-items/position', [ContentModelItemController::class, 'updatePosition'])->name('content-model.items.update.position');

    Route::post('content-model-items/list', [ContentModelItemController::class, 'showList'])->name('content-model.items.list');

    Route::get('content-model-items/search/{query?}/{contentModelId?}', [ContentModelItemController::class, 'searchItems'])->name('content-model.items.search');

    Route::put('content-model-items/related/{contentModelItem}', [ContentModelItemController::class, 'updateRelatedItems'])->name('content-model.items.related');

    Route::put('sections/{section}/data-source-page', [SectionController::class, 'updateDataSourcePage'])->name('sections.update.data-source-page');

    Route::put('sections/{section}/duplicate', [SectionController::class, 'duplicateSection'])->name('sections.update.duplicate');

    Route::put('sections/{section}/copy-data', [SectionController::class, 'copySectionData'])->name('sections.update.copy-data');

    Route::get('sections/{slug}/link/{linkId}/page/{pageId}', [SectionController::class, 'showLinkedSection'])->name('sections.show.linked');

    Route::put('permalinks', [PermalinkController::class, 'updateAll'])->name('permalinks.update.all');

    Route::apiResource('redirects', RedirectController::class)->except(['show']);

    Route::delete('missing-pages', [MissingPageController::class, 'clear'])->name('missing-pages.clear');

    Route::apiResource('missing-pages', MissingPageController::class)->only(['index', 'update', 'destroy']);
});

// The controller asks for the permission that goes with the type of content
Route::middleware('auth:sanctum')
    ->prefix('content-versions/{type}/{key}')
    ->whereIn('type', ContentHistory::TYPES)
    ->controller(ContentVersionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('content-versions.index');
        Route::get('{version}', 'show')->whereNumber('version')->name('content-versions.show');
        Route::post('{version}/restore', 'restore')->whereNumber('version')->name('content-versions.restore');
    });

Route::middleware('auth:sanctum')
    ->prefix('content-drafts')
    ->controller(ContentDraftController::class)
    ->group(function () {
        Route::put('/', 'save')->name('content-drafts.save');
        Route::get('{type}', 'index')->whereIn('type', ContentHistory::TYPES)->name('content-drafts.index');
        Route::get('{type}/{key}', 'show')->whereIn('type', ContentHistory::TYPES)->name('content-drafts.show');
        Route::delete('{type}/{key}', 'destroy')->whereIn('type', ContentHistory::TYPES)->name('content-drafts.destroy');
    });

// The forms can be chosen in a page, and their messages sorted by form
Route::get('forms', [FormController::class, 'index'])->name('forms.index')->middleware(['auth:sanctum', 'permission:'.implode('|', [
    PermissionList::MANAGE_CONTENT->value,
    PermissionList::USE_VISUAL_EDITOR->value,
    PermissionList::MANAGE_FORM_MESSAGES->value,
])]);

// What the visitors send can hold personal data: it has its own permission
Route::middleware(['auth:sanctum', 'permission:'.PermissionList::MANAGE_FORM_MESSAGES->value])
    ->controller(FormMessageController::class)
    ->group(function () {
        Route::get('forms/{form}/export', 'export')->name('forms.export');
        Route::get('form-messages', 'index')->name('form-messages.index');
        Route::put('form-messages', 'updateMany')->name('form-messages.update-many');
        Route::post('form-messages/delete', 'destroyMany')->name('form-messages.delete-many');
        Route::get('form-messages/{formMessage}', 'show')->name('form-messages.show');
        Route::put('form-messages/{formMessage}', 'update')->name('form-messages.update');
        Route::get('form-messages/{formMessage}/files/{key}', 'download')->name('form-messages.file');
    });

Route::apiResource('pages', PageController::class)->only(['index', 'show']);

Route::apiResource('menus', MenuController::class)->only(['index', 'show']);

Route::apiResource('menu/items', MenuItemController::class)->only(['index', 'show'])->parameters(['items' => 'menuItem'])->names('menu.items');

Route::apiResource('menu-settings', MenuSettingController::class)->only(['index', 'show']);

Route::apiResource('menu-locations', MenuLocationController::class)->only(['index', 'show']);

Route::apiResource('menu-item-groups', MenuItemGroupController::class)->only(['index', 'show']);

Route::apiResource('menu-item-types', MenuItemTypeController::class)->only(['index', 'show']);

Route::apiResource('sections', SectionController::class)->only(['index', 'show']);

Route::apiResource('permalinks', PermalinkController::class)->only(['index', 'show']);

Route::apiResource('content-models', ContentModelController::class)->only(['index', 'show']);

Route::apiResource('content-model/items', ContentModelItemController::class)->only(['index', 'show'])->parameters(['items' => 'contentModelItem'])->names('content-model.items');

Route::get('site-forms/{name}', [SiteFormController::class, 'show'])->name('site-forms.show');

Route::post('site-forms/{name}/messages', [SiteFormController::class, 'store'])
    ->middleware('throttle:creopse-forms')->name('site-forms.send');

Route::post('content-model/user-items', [ContentModelItemController::class, 'storeUserItem'])
    ->middleware('throttle:creopse-forms');

Route::put('content-model/user-items/{contentModelItem}', [ContentModelItemController::class, 'updateUserItem']);

Route::delete('content-model/user-items/{contentModelItem}', [ContentModelItemController::class, 'destroyUserItem']);

Route::get('section-data/{sectionSlug}/source/{pageSlug}/link/{linkId}', [SectionController::class, 'getSectionData'])->name('section.data');
