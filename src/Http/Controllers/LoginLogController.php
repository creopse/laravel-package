<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\LoginLogEvent;
use Creopse\Creopse\Models\LoginLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LoginLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'events' => ['sometimes', 'array'],
            'events.*' => [Rule::enum(LoginLogEvent::class)],
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $logs = LoginLog::with(['user' => fn ($query) => $query->withTrashed()->without(['profile', 'place'])])
            ->when($data['events'] ?? null, fn ($query, $events) => $query->whereIn('event', $events))
            ->latest('id')
            ->paginate((int) ($data['page_size'] ?? 20));

        return $this->sendResponse([
            'items' => $logs->getCollection()->map(fn (LoginLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'user_name' => $log->user ? (trim($log->user->fullname) ?: $log->user->username) : null,
                'identifier' => $log->user ? $log->user->email : $log->identifier,
                'ip_address' => $log->ip_address,
                'device' => $log->device,
                'created_at' => $log->getAttribute('created_at'),
            ]),
            'total' => $logs->total(),
        ]);
    }
}
