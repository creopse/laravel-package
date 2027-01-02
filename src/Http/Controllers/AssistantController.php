<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Exceptions\AssistantException;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Models\Page;
use Creopse\Creopse\Services\Assistant\Assistant;
use Creopse\Creopse\Services\Assistant\AssistantSettings;
use Creopse\Creopse\Services\Assistant\Suggestions;
use Creopse\Creopse\Services\Assistant\Writing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The assistant proposes texts: nothing is saved here.
 */
class AssistantController extends Controller
{
    public function settings(): JsonResponse
    {
        return $this->sendResponse(AssistantSettings::current());
    }

    /**
     * Without a key, the one already there stays. An empty one removes it. It is
     * for the provider of the model, unless another one is named.
     */
    public function updateSettings(Request $request, Assistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'api_key' => ['sometimes', 'nullable', 'string', 'max:500', 'regex:/^[\x21-\x7E]+$/'],
            'model' => ['required', Rule::in(AssistantSettings::models())],
            'provider' => ['sometimes', Rule::in(array_keys(AssistantSettings::MODELS))],
            'monthly_limit' => ['required', 'integer', 'between:1,'.AssistantSettings::MAX_LIMIT],
        ]);

        $ofModel = AssistantSettings::providerOf($data['model']);
        $provider = $data['provider'] ?? $ofModel;

        if (filled($data['api_key'] ?? null)) {
            try {
                $assistant->check($data['api_key'], $provider === $ofModel ? $data['model'] : array_key_first(AssistantSettings::MODELS[$provider]));
            } catch (AssistantException $e) {
                return $this->refuse($e);
            }
        }

        if (array_key_exists('api_key', $data)) {
            AssistantSettings::saveKey($data['api_key'], $provider);
        }

        AssistantSettings::saveChoices($data['model'], (int) $data['monthly_limit']);

        return $this->sendResponse(AssistantSettings::current(), ResponseStatusCode::OK, 'Assistant settings saved');
    }

    /**
     * To know the price before asking for many images
     */
    public function altEstimate(): JsonResponse
    {
        return $this->sendResponse(AssistantSettings::altEstimate());
    }

    public function alt(MediaFile $mediaFile, Suggestions $suggestions): JsonResponse
    {
        try {
            return $this->sendResponse(['alt' => $suggestions->alt($mediaFile)]);
        } catch (AssistantException $e) {
            return $this->refuse($e);
        }
    }

    public function seo(Page $page, Suggestions $suggestions): JsonResponse
    {
        try {
            return $this->sendResponse($suggestions->seo($page));
        } catch (AssistantException $e) {
            return $this->refuse($e);
        }
    }

    public function write(Request $request, Writing $writing): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.Writing::MAX_LENGTH],
            'action' => ['required', Rule::in(array_keys(Writing::ACTIONS))],
            'html' => ['boolean'],
            'previous' => ['nullable', 'string', 'max:'.Writing::MAX_LENGTH * 2],
        ]);

        try {
            return $this->sendResponse(['text' => $writing->rework(
                $data['text'],
                $data['action'],
                (bool) ($data['html'] ?? false),
                $data['previous'] ?? null,
            )]);
        } catch (AssistantException $e) {
            return $this->refuse($e);
        }
    }

    private function refuse(AssistantException $e): JsonResponse
    {
        $isAboutContent = in_array($e->reason, [
            ResponseErrorCode::ASSISTANT_IMAGE_NOT_READ,
            ResponseErrorCode::ASSISTANT_NO_TEXT,
            ResponseErrorCode::ASSISTANT_REFUSED,
        ], true);

        return $this->sendResponse(
            null,
            $isAboutContent ? ResponseStatusCode::UNPROCESSABLE_ENTITY : ResponseStatusCode::SERVICE_UNAVAILABLE,
            'The assistant gave no text',
            $e->reason
        );
    }
}
