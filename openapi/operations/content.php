<?php

use Creopse\Creopse\Tests\Support\OpenApi\Crud;

$base = ['baseUpdatedAt?' => 'datetime? # The `updatedAt` the change starts from. If the content has changed since, the answer is 409', 'draftRevision?' => 'int? # Deletes this draft once the change is saved'];
$changed = [409 => '`content/changed`: the content has changed since `baseUpdatedAt`'];
$page = [
    'name' => 'string',
    'title' => 'text',
    'content?' => 'text?',
    'seo?' => '@PageSeo?',
    'position?' => 'int',
    'sectionsIds?' => '[int] # The sections to place on the page',
    'sectionsOrder?' => 'any',
    'sectionsDisabled?' => 'any',
];
$section = ['name' => 'string', 'title' => 'text', 'content?' => 'text?', 'dataStructure?' => 'any', 'settingsStructure?' => 'any'];
$menuItem = [
    'menuId' => 'int',
    'title' => 'text',
    'targetType' => 'enum(external-link|page-link|content-link)',
    'position' => 'int',
    'isActive' => 'bool',
    'isVisible' => 'bool',
    'description?' => 'text?',
    'path?' => 'string?',
    'url?' => 'string?',
    'controller?' => 'string?',
    'parentId?' => 'int?',
    'color?' => 'string?',
    'icon?' => 'string?',
    'image?' => 'string?',
    'pageId?' => 'int?',
    'sectionKey?' => 'string?',
    'menuItemGroupId?' => 'int?',
    'menuItemTypeId?' => 'int?',
    'contentType?' => 'enum(news-tag|news-category|news-article|content-model)?',
    'contentId?' => 'int?',
];
$permalink = ['pathPrefix' => 'string', 'contentType' => 'enum(news-tag|news-category|news-article|content-model)', 'contentParam' => 'string', 'contentId?' => 'int?', 'pageId?' => 'int?'];
$item = [
    'contentModelId' => 'int',
    'title' => 'text',
    'contentModelData?' => 'any',
    'isActive' => 'bool',
    'position?' => 'int',
    'createdByType' => 'enum(user|admin|system)',
    'createdBy?' => 'int?',
];
$named = ['name' => 'string', 'description?' => 'string?'];
$key = 'The id of the content, or `{pageId}:{sectionId}:{linkId}` for a section.';

return [
    'Pages and sections' => [
        'GET /pages' => [
            'The pages, in their order',
            'query' => ['basic' => 'bool # Without the sections'],
            'returns' => '[@Page|@PageSummary]',
        ],
        'GET /pages/{page}' => ['A page with its sections', 'returns' => '@Page'],
        'POST /pages' => ['Create a page', 'body' => $page, 'status' => 201, 'returns' => '@Page'],
        'PUT /pages/{page}' => [
            'Change a page',
            'body' => [...Crud::optional($page), 'removedSectionsIds?' => [['id' => 'int', 'linkId' => 'string']], ...$base],
            'returns' => '@Page',
            'errors' => $changed,
        ],
        'DELETE /pages/{page}' => ['Delete a page'],
        'PUT /pages/position' => ['Order the pages', 'body' => Crud::ORDER],
        'GET /sections' => ['The sections', 'returns' => '[@Section]'],
        'GET /sections/{section}' => ['A section', 'returns' => '@Section'],
        'GET /section-data/{sectionSlug}/source/{pageSlug}/link/{linkId}' => ['The content of a section on a page', 'returns' => 'any'],
        'GET /sections/{slug}/link/{linkId}/page/{pageId}' => ['A section with its place on a page', 'returns' => 'any'],
        'POST /sections' => ['Create a section', 'body' => $section, 'status' => 201, 'returns' => '@Section'],
        'PUT /sections/{section}' => [
            'Change a section, or its content on a page',
            'The content is the one of `dataSourcePageId` and `dataSourceLinkId`.',
            'body' => [
                ...Crud::optional($section),
                'dataSourcePageId?' => 'int',
                'dataSourceLinkId?' => 'string',
                'data?' => 'any # The content, by field',
                'settings?' => 'any',
                'pageId?' => 'int # With `linkId` and `linkTitle`, to rename the section on a page',
                'linkId?' => 'string',
                'linkTitle?' => 'string?',
                ...$base,
            ],
            'returns' => '@Section',
            'errors' => $changed,
        ],
        'DELETE /sections/{section}' => ['Delete a section'],
        'PUT /sections/{section}/data-source-page' => [
            'Choose the page whose content a section shows',
            'body' => ['pageId' => 'int', 'linkId' => 'string', 'sourcePageId' => 'int? # null for no source', 'sourceLinkId?' => 'string # Needed with a `sourcePageId`'],
            'returns' => '@Section',
        ],
        'PUT /sections/{section}/duplicate' => ['Place a section once more on a page, with the same content', 'body' => ['pageId' => 'int', 'linkId' => 'string'], 'returns' => ['newLinkId' => 'string']],
        'PUT /sections/{section}/copy-data' => ['Copy the content of a section to another place', 'body' => ['fromPageId' => 'int', 'fromLinkId' => 'string', 'toPageId' => 'int', 'toLinkId' => 'string']],
    ],

    'Menus' => [
        ...Crud::of('/menus/{menu}', 'menu', 'Menu', ['name' => 'string', 'title' => 'text', 'description?' => 'text?', 'data?' => 'any', 'menuLocationId?' => 'int? # Takes the place from the menu that had it']),
        'GET /menu/items' => [
            'The items of the menus, in their order',
            'query' => ['menuId' => 'int', 'menuName' => 'string', ...Crud::SEARCH],
            'returns' => 'list(items:@MenuItem)',
        ],
        'GET /menu/items/{menuItem}' => ['A menu item', 'returns' => '@MenuItem'],
        'POST /menu/items' => ['Create a menu item', 'body' => $menuItem, 'status' => 201, 'returns' => '@MenuItem'],
        'PUT /menu/items/{menuItem}' => ['Change a menu item', 'body' => Crud::optional($menuItem), 'returns' => '@MenuItem'],
        'DELETE /menu/items/{menuItem}' => ['Delete a menu item and those it holds'],
        'PUT /menu/items/position' => ['Order the menu items', 'body' => Crud::ORDER],
        ...Crud::of('/menu-settings/{menu_setting}', 'menu setting', 'MenuSetting', ['key' => 'string', 'defaultValue?' => 'string?', 'description?' => 'string?']),
        ...Crud::of('/menu-locations/{menu_location}', 'menu location', 'NamedEntry', $named),
        ...Crud::of('/menu-item-groups/{menu_item_group}', 'menu item group', 'NamedEntry', $named),
        ...Crud::of('/menu-item-types/{menu_item_type}', 'menu item type', 'NamedEntry', $named),
    ],

    'Content models' => [
        ...Crud::of('/content-models/{content_model}', 'content model', 'ContentModel', [
            'name' => 'string',
            'title' => 'text',
            'intent' => 'enum(editorial-content|user-data|system-data)',
            'accessScope' => 'enum(internal|user-editable)',
            'hasPermalink' => 'bool # Creates or deletes the permalink of the model. Without it, a change deletes the permalink',
            'description?' => 'text?',
            'image?' => 'string?',
            'dataStructure?' => 'any',
            'titleFieldName?' => 'string?',
        ], ['intent' => 'enum(editorial-content|user-data|system-data)', 'accessScope' => 'enum(internal|user-editable)']),
        'GET /content-model/items' => [
            'The items that the caller can see',
            'Without the right to manage the content, only the active items, and those the caller sent.',
            'query' => [
                'contentModelId' => 'int',
                'contentModelName' => 'string',
                'isActive' => 'bool',
                'createdByType' => 'enum(user|admin|system)',
                'createdBy' => 'int',
                'dataFilters' => 'any # Conditions on the values: `dataFilters[0][key]=city&dataFilters[0][operator]==&dataFilters[0][value]=Lome`. Operators: `=`, `!=`, `>`, `>=`, `<`, `<=`, `like`, `json_contains`',
                'sortBy' => 'string # `title`, `position`, `created_at`, `updated_at`, `is_active`, `created_by`, or `index.{field}` for a value. The newest first without it',
                'sortDirection' => 'enum(asc|desc)',
                ...Crud::SEARCH,
            ],
            'returns' => 'list(items:@ContentModelItem)',
        ],
        'GET /content-model/items/{contentModelItem}' => ['An item', 'returns' => '@ContentModelItem'],
        'POST /content-model/items' => ['Create an item', 'body' => $item, 'status' => 201, 'returns' => '@ContentModelItem'],
        'PUT /content-model/items/{contentModelItem}' => [
            'Change an item',
            'body' => [...Crud::optional($item), 'relatedItems?' => '[int]', ...$base],
            'returns' => '@ContentModelItem',
            'errors' => $changed,
        ],
        'DELETE /content-model/items/{contentModelItem}' => ['Delete an item'],
        'PUT /content-model-items/position' => ['Order the items', 'body' => Crud::ORDER],
        'POST /content-model-items/list' => ['Several items, by id', 'body' => Crud::IDS, 'returns' => '[@ContentModelItem]'],
        'GET /content-model-items/search/{query?}/{contentModelId?}' => ['Find items by their text', 'returns' => '[@ContentModelItem]'],
        'PUT /content-model-items/related/{contentModelItem}' => ['Relate items to an item', 'body' => ['relatedItems' => '[int]'], 'returns' => '@ContentModelItem'],
        'POST /content-model/user-items' => [
            'Send an item from the site',
            'For the models whose `accessScope` is `user-editable`. The item is not active until someone approves it. The `required` fields of the model are checked.',
            'body' => ['contentModelId' => 'int', 'title?' => 'text?', 'contentModelData?' => 'any', 'trap?' => 'string? # The hidden field that only robots fill. Leave it empty'],
            'status' => 201,
            'returns?' => '@ContentModelItem',
            'errors' => [403 => 'The model does not take the items of the visitors', 422 => '`form/invalid_data`, with the errors by field'],
        ],
        'PUT /content-model/user-items/{contentModelItem}' => [
            'Change an item sent from the site',
            'For the signed-in account that sent it, or with `manage-content`.',
            'body' => ['contentModelId?' => 'int', 'title?' => 'text?', 'contentModelData?' => 'any', 'relatedItems?' => '[int]'],
            'returns' => '@ContentModelItem',
            'errors' => [403 => 'The item was sent by someone else'],
        ],
        'DELETE /content-model/user-items/{contentModelItem}' => ['Delete an item sent from the site', 'For the signed-in account that sent it, or with `manage-content`.', 'errors' => [403 => 'The item was sent by someone else']],
    ],

    'Addresses' => [
        ...Crud::of('/permalinks/{permalink}', 'permalink', 'Permalink', $permalink),
        'PUT /permalinks' => [
            'Save several permalinks at once',
            'Those without `permalinkId` are created.',
            'body' => [[...$permalink, 'permalinkId?' => 'int']],
        ],
        'GET /redirects' => ['The redirects', 'returns' => '[@Redirect]'],
        'POST /redirects' => [
            'Create a redirect',
            'body' => ['source' => 'string # The old address. It can end with `/*`', 'target' => 'string # A path of the site, or a full address', 'isPermanent?' => 'bool'],
            'status' => 201,
            'returns' => '@Redirect',
            'errors' => [422 => '`form/invalid_data`, `redirect/source_refused`, `redirect/already_exists` or `redirect/loop`'],
        ],
        'PUT /redirects/{redirect}' => [
            'Change a redirect',
            'body' => ['source' => 'string', 'target' => 'string', 'isPermanent?' => 'bool'],
            'returns' => '@Redirect',
            'errors' => [422 => '`form/invalid_data`, `redirect/source_refused`, `redirect/already_exists` or `redirect/loop`'],
        ],
        'DELETE /redirects/{redirect}' => ['Delete a redirect'],
        'GET /missing-pages' => ['The addresses asked for that do not exist, the most asked first', 'returns' => '[@MissingPage]'],
        'PUT /missing-pages/{missing_page}' => ['Ignore an address, or not', 'body' => ['isIgnored' => 'bool'], 'returns' => '@MissingPage'],
        'DELETE /missing-pages/{missing_page}' => ['Delete an address'],
        'DELETE /missing-pages' => ['Delete all the addresses that are not ignored'],
    ],

    'Versions and drafts' => [
        'GET /content-versions/{type}/{key}' => [
            'The versions of a content, the newest first',
            'With `manage-news` for an `article`, `manage-content` for an `item`, a `page` or a `section`. '.$key,
            'returns' => [['id' => 'int', 'createdAt' => 'datetime?', 'restoredFrom' => 'datetime?', 'user' => 'string?', 'isCurrent' => 'bool', 'changes' => [['field' => 'string?', 'labels' => '[text]']]]],
        ],
        'GET /content-versions/{type}/{key}/{version}' => [
            'What restoring a version would change',
            'returns' => [['field' => 'string?', 'labels' => '[text]', 'lang' => 'string?', 'before' => 'any', 'after' => 'any', 'sameText' => 'bool']],
        ],
        'POST /content-versions/{type}/{key}/{version}/restore' => ['Restore a version'],
        'GET /content-drafts/{type}' => ['The contents that have a draft', '`page` also gives the sections.', 'returns' => '[@ContentDraft]'],
        'GET /content-drafts/{type}/{key}' => ['A draft', 'The answer has no `data` when there is none. '.$key, 'returns?' => '@ContentDraft'],
        'PUT /content-drafts' => [
            'Save drafts, all or none',
            'body' => [
                'drafts' => [['type' => 'enum(article|item|section|page)', 'key' => 'string', 'state' => 'string # JSON as text', 'baseUpdatedAt?' => 'datetime?', 'revision?' => 'int? # The one of the draft the change starts from']],
                'overwrite?' => 'bool # Replaces a draft that has changed since',
            ],
            'returns' => '[@ContentDraft]',
            'errors' => [404 => 'One of the contents does not exist', 409 => '`content/draft_changed`: a draft has changed since its `revision`'],
        ],
        'DELETE /content-drafts/{type}/{key}' => ['Delete a draft'],
    ],
];
