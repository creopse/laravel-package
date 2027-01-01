<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Models\Redirect;
use Creopse\Creopse\Services\Redirects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RedirectController extends Controller
{
    public function __construct(private readonly Redirects $redirects) {}

    public function index()
    {
        return $this->sendResponse(Redirect::latest('id')->get()->map($this->present(...)));
    }

    public function store(Request $request)
    {
        return $this->save($request, new Redirect, ResponseStatusCode::CREATED);
    }

    public function update(Request $request, Redirect $redirect)
    {
        return $this->save($request, $redirect, ResponseStatusCode::OK);
    }

    public function destroy(Redirect $redirect)
    {
        $redirect->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Redirect deleted successfully');
    }

    private function save(Request $request, Redirect $redirect, ResponseStatusCode $status): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'source' => ['required', 'string', 'max:500'],
            // "//site.com" is the address of another site, which looks like one of this site
            'target' => ['required', 'string', 'max:2000', 'regex:~^(/(?![/\\\\])|https?://[^/\s]+)[^\s\\\\]*$~i'],
            'is_permanent' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->refuse(ResponseErrorCode::FORM_INVALID_DATA, $validator->errors());
        }

        $redirect->fill([
            'source' => Redirects::normalize($request->input('source')),
            'target' => $request->input('target'),
            'is_permanent' => $request->boolean('is_permanent', $redirect->is_permanent ?? true),
        ]);

        // The home page always exists, and "/*" would hide every missing page
        if (in_array(explode('?', $redirect->source)[0], ['/', '/*'], true) || substr_count($redirect->source, '*') > (int) str_ends_with($redirect->source, '/*')) {
            return $this->refuse(ResponseErrorCode::REDIRECT_SOURCE_REFUSED);
        }

        $known = Redirect::where('source_hash', Redirects::hash($redirect->source));

        if ($known->when($redirect->id, fn ($query, $id) => $query->whereKeyNot($id))->exists()) {
            return $this->refuse(ResponseErrorCode::REDIRECT_ALREADY_EXISTS);
        }

        if ($this->redirects->loops($redirect)) {
            return $this->refuse(ResponseErrorCode::REDIRECT_LOOP);
        }

        $redirect->save();
        $this->redirects->forgetCovered($redirect);

        return $this->sendResponse($this->present($redirect->refresh()), $status, 'Redirect saved successfully');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Redirect $redirect): array
    {
        // A page that came back takes its address again
        return [...$redirect->toArray(), 'page_exists' => $this->redirects->pageExists($redirect->source)];
    }

    private function refuse(ResponseErrorCode $code, mixed $errors = null): JsonResponse
    {
        return $this->sendResponse($errors, ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Redirect refused', $code);
    }
}
