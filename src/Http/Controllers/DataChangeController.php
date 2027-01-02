<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Http\Resources\DataChangeResource;
use Creopse\Creopse\Models\DataChange;
use Illuminate\Http\Request;

class DataChangeController extends Controller
{
    /**
     * Display a paginated listing of the resource with search query.
     */
    public function index(Request $request)
    {
        $pageSize = $this->pageSize($request);
        $query = $request->query('query');

        if ($pageSize) {

            $items = DataChange::query();

            if ($query) {
                $items = $items->where(function ($q) use ($query) {
                    $q->where('table_name', 'like', '%'.$query.'%');
                });
            }

            $items = $items->paginate($pageSize);

            return $this->sendResponse([
                'items' => DataChangeResource::collection($items),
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
            DataChangeResource::collection(DataChange::all())
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(DataChange $dataChange)
    {
        return $this->sendResponse(new DataChangeResource($dataChange));
    }

    /**
     * Display the specified resource by table name.
     */
    public function showByTableName(string $tableName)
    {
        $dataChange = Functions::rememberModel(
            "data_change_{$tableName}",
            3600 * 24,
            DataChange::class,
            fn () => DataChange::where('table_name', $tableName)->first()
        );

        return $this->sendResponse(new DataChangeResource($dataChange));
    }
}
