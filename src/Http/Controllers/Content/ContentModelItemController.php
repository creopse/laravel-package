<?php

namespace Creopse\Creopse\Http\Controllers\Content;

use Creopse\Creopse\Enums\ContentModel\AccessScope;
use Creopse\Creopse\Enums\ContentModel\ItemCreatorType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Events\Content\UserEntryEvent;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Http\Requests\Content\ContentModelItemRequest;
use Creopse\Creopse\Http\Resources\Content\ContentModelItemResource;
use Creopse\Creopse\Models\ContentModel;
use Creopse\Creopse\Models\ContentModelItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentModelItemController extends Controller
{
    /**
     * Display a paginated listing of the resource with search query.
     */
    public function index(Request $request)
    {
        $pageSize = $this->pageSize($request);

        $prepareQuery = function () use ($request) {
            $query = $request->query('query');
            $isActive = $this->queryParameter($request, 'isActive');
            $contentModelId = $this->queryParameter($request, 'contentModelId');
            $contentModelName = $this->queryParameter($request, 'contentModelName');
            $createdByType = $this->queryParameter($request, 'createdByType');
            $createdBy = $this->queryParameter($request, 'createdBy');
            $dataFilters = $this->queryParameter($request, 'dataFilters', []);
            $sortBy = $this->queryParameter($request, 'sortBy');
            $sortDirection = strtolower($this->queryParameter($request, 'sortDirection', 'asc'));

            $items = ContentModelItem::visibleTo($request->user('sanctum'));

            if ($contentModelId) {
                $items = $items->where('content_model_id', $contentModelId);
            } elseif ($contentModelName) {
                $contentModel = ContentModel::where('name', $contentModelName)->first();

                if ($contentModel) {
                    $items = $items->where('content_model_id', $contentModel->id);
                } else {
                    $items = $items->whereRaw('0 = 1');
                }
            }

            if ($query) {
                $search = mb_strtolower($query);
                $items = $items->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(title) LIKE ?', ['%'.$search.'%'])
                        ->orWhereRaw('LOWER(CAST(content_model_data AS CHAR)) LIKE ?', ['%'.$search.'%']);
                });
            }

            if (! is_null($isActive)) {
                $items = $items->where('is_active', filter_var($isActive, FILTER_VALIDATE_BOOLEAN));
            }

            if ($createdByType) {
                $items = $items->where('created_by_type', $createdByType);
            }

            if ($createdBy) {
                $items = $items->where('created_by', $createdBy);
            }

            // Allowed scalar operators for content_model_data->index fields.
            // NOTE: 'json_contains' targets JSON objects/arrays and is only supported
            // on MySQL/MariaDB via JSON_CONTAINS(). It will NOT work on PostgreSQL or SQLite.
            $allowedOperators = ['=', '!=', '>', '>=', '<', '<=', 'like', 'json_contains'];

            $items = $items->where(function ($q) use ($dataFilters, $allowedOperators) {
                foreach ($dataFilters as $filter) {
                    $key = $filter['key'] ?? null;
                    $value = $filter['value'] ?? null;
                    $operator = $filter['operator'] ?? '=';

                    if (
                        $key &&
                        ! is_null($value) &&
                        preg_match('/^[a-zA-Z0-9_]+$/', $key) &&
                        in_array($operator, $allowedOperators)
                    ) {
                        if ($operator === 'json_contains') {
                            // JSON_CONTAINS checks if a value exists inside a JSON object or array.
                            // '.*' extracts all values from the object to allow value-based search.
                            // json_encode() ensures proper type casting (int vs string).
                            $q->whereRaw(
                                "JSON_CONTAINS(JSON_EXTRACT(content_model_data, '$.index.{$key}.*'), ?)",
                                [json_encode(is_numeric($value) ? (int) $value : $value)]
                            );
                        } else {
                            $value = $operator === 'like' ? "%{$value}%" : $value;
                            $q->where("content_model_data->index->{$key}", $operator, $value);
                        }
                    }
                }
            });

            // --- Sorting ---
            $sortDirection = in_array($sortDirection, ['asc', 'desc']) ? $sortDirection : 'asc';

            // Native, whitelisted columns. Add to this list as needed.
            $sortableColumns = ['title', 'position', 'created_at', 'updated_at', 'is_active', 'created_by'];

            if ($sortBy) {
                if (in_array($sortBy, $sortableColumns)) {
                    $items = $items->orderBy($sortBy, $sortDirection);
                } elseif (preg_match('/^index\.([a-zA-Z0-9_]+)$/', $sortBy, $matches)) {
                    // Sort on a JSON "index" field, e.g. sortBy=index.price
                    $jsonKey = $matches[1];
                    $items = $items->orderByRaw(
                        "JSON_UNQUOTE(JSON_EXTRACT(content_model_data, '$.index.{$jsonKey}')) {$sortDirection}"
                    );
                }
                // Unrecognized sortBy is silently ignored rather than throwing,
                // to avoid breaking the listing UI on a bad/stale query param.
            } else {
                $items = $items->orderBy('created_at', 'desc');
            }

            return $items;
        };

        $items = $prepareQuery();

        if ($pageSize) {

            $items = $items->paginate($pageSize);

            return $this->sendResponse([
                'items' => ContentModelItemResource::collection($items),
                'meta' => [
                    'links' => [
                        'first' => $items->url(1),
                        'last' => $items->url($items->lastPage()),
                        'prev' => $items->previousPageUrl(),
                        'next' => $items->nextPageUrl(),
                    ],
                    'currentPage' => $items->currentPage(),
                    'perPage' => $items->perPage(),
                    'total' => $items->total(),
                    'lastPage' => $items->lastPage(),
                ],
            ]);
        }

        return $this->sendResponse(
            ContentModelItemResource::collection($items->get())
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ContentModelItemRequest $request)
    {
        $request->validated();

        $contentModelItem = ContentModelItem::create([
            'title' => $request->input('title'),
            'content_model_data' => $request->input('content_model_data'),
            'is_active' => $request->input('is_active'),
            'position' => $request->input('position', 0),
            'content_model_id' => $request->input('content_model_id'),
            'created_by_type' => $request->input('created_by_type'),
            'created_by' => $request->input('created_by'),
        ]);

        return $this->sendResponse(
            new ContentModelItemResource($contentModelItem),
            ResponseStatusCode::CREATED,
            'ContentModelItem created successfully'
        );
    }

    /**
     * Store a newly created resource in storage by user.
     */
    public function storeUserItem(Request $request)
    {
        $contentModel = ContentModel::where('name', $request->input('content_model_id'))->first();

        if ($contentModel && $contentModel->access_scope == AccessScope::USER_EDITABLE->value) {

            $contentModelItem = ContentModelItem::create([
                'title' => $request->input('title'),
                'content_model_data' => $request->input('content_model_data'),
                'is_active' => false,
                'content_model_id' => $contentModel->id,
                'created_by_type' => ItemCreatorType::USER->value,
                // SEC: the author can read, edit and delete the item, so it
                // is the caller (null for a guest), never the request input.
                'created_by' => $request->user('sanctum')?->getAuthIdentifier(),
            ]);

            event(new UserEntryEvent($contentModel->id));

            return $this->sendResponse(
                new ContentModelItemResource($contentModelItem),
                ResponseStatusCode::CREATED,
                'ContentModelItem created successfully'
            );
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::INTERNAL_SERVER_ERROR,
            'ContentModelItem cannot be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, ContentModelItem $contentModelItem)
    {
        abort_unless($contentModelItem->isVisibleTo($request->user('sanctum')), 404);

        return $this->sendResponse(new ContentModelItemResource($contentModelItem));
    }

    /**
     * Display the list of specified resources.
     */
    public function showList(Request $request)
    {
        $items = ContentModelItem::whereIn('id', $request->input('ids') ?? [])->get();

        return $this->sendResponse(ContentModelItemResource::collection($items));
    }

    /**
     * Display the search result for a given query.
     */
    public function searchItems(Request $request, string $query = '', ?int $contentModelId = null)
    {
        $items = ContentModelItem::query();

        if ($contentModelId) {
            $items = $items->where('content_model_id', $contentModelId);
        }

        /* $fields = [
            'title',
            'titre',
            'name',
            'nom',
            'label',
            'text',
            'texte',
            'slug',
            'subject',
            'sujet',
            'summary',
            'description',
            'content',
            'body',
        ];

        $items = $items->where(function ($q) use ($query, $fields) {
            $q->where('title', 'like', '%' . $query . '%');
            foreach ($fields as $field) {
                $q->orWhere("content_model_data->index->$field", 'like', '%' . $query . '%');
            }
        }); */

        $search = mb_strtolower($query);

        $items = $items->where(function ($q) use ($search) {
            $q->whereRaw('LOWER(title) LIKE ?', ['%'.$search.'%'])
                ->orWhereRaw('LOWER(CAST(content_model_data AS CHAR)) LIKE ?', ['%'.$search.'%']);
        });

        $items = $items->get();

        return $this->sendResponse(ContentModelItemResource::collection($items));
    }

    /**
     * Attaches relationships to a given ContentModelItem while ensuring no duplicate or reversed
     * relationships exist. If a reversed relationship is found, it is removed before attaching
     * the new relationship. This method normalizes and processes each provided related item ID.
     */
    private function attachRelationships(ContentModelItem $contentModelItem, array $relatedItems)
    {
        foreach ($relatedItems as $relatedItemId) {
            // Check if the reversed relationship exists
            $reversedExists = DB::table('content_model_item_relationships')
                ->where('item_id', $relatedItemId)
                ->where('related_item_id', $contentModelItem->id)
                ->exists();

            if ($reversedExists) {
                // Delete the reversed relationship
                DB::table('content_model_item_relationships')
                    ->where('item_id', $relatedItemId)
                    ->where('related_item_id', $contentModelItem->id)
                    ->delete();
            }

            // Insert the new relationship
            $contentModelItem->relatedItems()->attach($relatedItemId);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ContentModelItem $contentModelItem)
    {
        $contentModelItem->update($request->except(['related_items']));

        if ($request->has('related_items')) {
            $this->attachRelationships($contentModelItem, $request->input('related_items'));
        }

        return $this->sendResponse(
            new ContentModelItemResource($contentModelItem),
            ResponseStatusCode::OK,
            'ContentModelItem updated successfully'
        );
    }

    /**
     * SEC: anyone used to be able to change or delete what others submitted.
     * An item sent by a guest has no author to recognize, so only content
     * managers can change it afterwards.
     */
    private function rejectUnlessSubmitter(Request $request, ContentModelItem $contentModelItem): void
    {
        $user = $request->user('sanctum');

        abort_unless(
            $contentModelItem->isSubmittedBy($user) || $user?->can(PermissionList::MANAGE_CONTENT->value),
            403
        );
    }

    /**
     * Update the specified resource in storage by user.
     */
    public function updateUserItem(Request $request, ContentModelItem $contentModelItem)
    {
        $contentModel = ContentModel::where('id', $contentModelItem->content_model_id)->first();

        if ($contentModel && $contentModel->access_scope == AccessScope::USER_EDITABLE->value) {
            $this->rejectUnlessSubmitter($request, $contentModelItem);

            // SEC: open mass assignment let a caller flip is_active to bypass moderation, spoof
            // created_by_type/created_by, or reassign content_model_id to
            // move the item into a different (possibly internal) content
            // model after this very check had already passed.
            $contentModelItem->update($request->only(['title', 'content_model_data']));

            if ($request->has('related_items')) {
                $this->attachRelationships($contentModelItem, $request->input('related_items'));
            }

            return $this->sendResponse(
                new ContentModelItemResource($contentModelItem),
                ResponseStatusCode::OK,
                'ContentModelItem updated successfully'
            );
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::INTERNAL_SERVER_ERROR,
            'ContentModelItem cannot be updated'
        );
    }

    public function updateRelatedItems(Request $request, ContentModelItem $contentModelItem)
    {
        $this->attachRelationships($contentModelItem, $request->input('related_items'));

        return $this->sendResponse(
            new ContentModelItemResource($contentModelItem),
            ResponseStatusCode::OK,
            'ContentModelItem related items updated successfully'
        );
    }

    /**
     * Update the position of a content model item.
     */
    public function updatePosition(Request $request)
    {
        $items = $request->input('items');

        foreach ($items as $index => $item) {
            ContentModelItem::where('id', $item['id'])->update([
                'position' => $index,
            ]);
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'ContentModelItem position updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ContentModelItem $contentModelItem)
    {
        $contentModelItem->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'ContentModelItem deleted successfully'
        );
    }

    /**
     * Remove the specified resource from storage by user.
     */
    public function destroyUserItem(Request $request, ContentModelItem $contentModelItem)
    {
        $contentModel = ContentModel::where('id', $contentModelItem->content_model_id)->first();

        if ($contentModel && $contentModel->access_scope == AccessScope::USER_EDITABLE->value) {
            $this->rejectUnlessSubmitter($request, $contentModelItem);

            $contentModelItem->delete();

            return $this->sendResponse(
                null,
                ResponseStatusCode::OK,
                'ContentModelItem deleted successfully'
            );
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::INTERNAL_SERVER_ERROR,
            'ContentModelItem cannot be deleted'
        );
    }

    /**
     * Remove permanently the specified resource from storage.
     */
    public function forceDestroy(ContentModelItem $contentModelItem)
    {
        $contentModelItem->forceDelete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'ContentModelItem deleted permanently successfully'
        );
    }

    /**
     * Restore the specified resource from storage.
     */
    public function restore(ContentModelItem $contentModelItem)
    {
        $contentModelItem->restore();

        return $this->sendResponse(
            new ContentModelItemResource($contentModelItem),
            ResponseStatusCode::OK,
            'ContentModelItem restored successfully'
        );
    }
}
