<?php

namespace Creopse\Creopse\Http\Controllers\Settings;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\Webhook;
use Creopse\Creopse\Models\WebhookDelivery;
use Creopse\Creopse\Services\Webhooks\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebhookController extends Controller
{
    /** Who cannot read these in the panel cannot send them elsewhere: one of them is enough */
    private const PERMISSIONS = [
        'form' => [PermissionList::MANAGE_FORM_MESSAGES],
        'user' => [PermissionList::VIEW_USERS],
        'comment' => [PermissionList::MANAGE_NEWS],
        'article' => [
            PermissionList::MANAGE_NEWS,
            PermissionList::CREATE_ARTICLE,
            PermissionList::EDIT_ARTICLE,
            PermissionList::DELETE_ARTICLE,
            PermissionList::MANAGE_CONTENT,
        ],
        'item' => [PermissionList::VIEW_CONTENT, PermissionList::MANAGE_CONTENT, PermissionList::USE_VISUAL_EDITOR],
    ];

    public function __construct(private readonly Webhooks $webhooks) {}

    public function index(): JsonResponse
    {
        $webhooks = Webhook::with(['lastDelivery' => fn ($last) => $last->select($this->columns())])->orderBy('id')->get();

        return $this->sendResponse($webhooks);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new Webhook, ResponseStatusCode::CREATED);
    }

    public function update(Request $request, Webhook $webhook): JsonResponse
    {
        return $this->save($request, $webhook, ResponseStatusCode::OK);
    }

    public function destroy(Webhook $webhook): JsonResponse
    {
        $webhook->delete();

        return $this->sendResponse(null, ResponseStatusCode::OK, 'Webhook deleted successfully');
    }

    public function secret(Request $request, Webhook $webhook): JsonResponse
    {
        $this->authorizeEvents($request, $webhook->events);

        return $this->sendResponse(['secret' => $webhook->secret]);
    }

    public function renewSecret(Request $request, Webhook $webhook): JsonResponse
    {
        $this->authorizeEvents($request, $webhook->events);
        $webhook->update(['secret' => Webhook::newSecret()]);

        return $this->sendResponse(['secret' => $webhook->secret]);
    }

    public function test(Webhook $webhook): JsonResponse
    {
        $delivery = $this->webhooks->prepare($webhook, Webhooks::TEST, ['message' => 'Hello from '.config('app.name')]);

        return $this->sendResponse($this->webhooks->attempt($delivery->id));
    }

    public function deliveries(Webhook $webhook): JsonResponse
    {
        $page = $webhook->deliveries()->latest('id')->select($this->columns())->paginate(20);

        return $this->sendResponse([
            'items' => $page->items(),
            'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function delivery(Request $request, WebhookDelivery $delivery): JsonResponse
    {
        $this->authorizeEvents($request, [$delivery->event]);

        return $this->sendResponse($delivery);
    }

    public function resend(Request $request, WebhookDelivery $delivery): JsonResponse
    {
        $this->authorizeEvents($request, [$delivery->event]);

        // A message on its way would be sent twice
        abort_if($delivery->next_attempt_at?->isFuture() && $delivery->attempts === 0, 409);
        abort_unless($delivery->webhook->is_active, 409);

        return $this->sendResponse($this->webhooks->resend($delivery));
    }

    private function save(Request $request, Webhook $webhook, ResponseStatusCode $status): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:2000', config('creopse.webhooks.allow_private') ? 'url:http,https' : 'url:https'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(Webhooks::EVENTS), 'distinct'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->sendResponse($validator->errors(), ResponseStatusCode::UNPROCESSABLE_ENTITY, 'Webhook refused', ResponseErrorCode::FORM_INVALID_DATA);
        }

        // Those it already had count too: changing its address is enough to read them
        $this->authorizeEvents($request, [...$request->input('events'), ...($webhook->events ?? [])]);

        $webhook->fill([...$validator->safe()->only(['name', 'url', 'is_active']), 'events' => array_values($request->input('events'))])->save();

        return $this->sendResponse($webhook->refresh(), $status, 'Webhook saved successfully');
    }

    /**
     * @param  array<int, string>  $events
     */
    private function authorizeEvents(Request $request, array $events): void
    {
        foreach (array_unique(array_map(fn (string $event) => Str::before($event, '.'), $events)) as $about) {
            $permissions = array_column(self::PERMISSIONS[$about] ?? [], 'value');

            abort_if($permissions !== [] && ! $request->user()?->canAny($permissions), 403);
        }
    }

    /**
     * Without what was sent, which can be long and personal.
     *
     * @return array<int, string>
     */
    private function columns(): array
    {
        return array_map(fn (string $column) => "webhook_deliveries.{$column}", [
            'id', 'webhook_id', 'event', 'status', 'attempts', 'response_code', 'next_attempt_at', 'created_at', 'updated_at',
        ]);
    }
}
