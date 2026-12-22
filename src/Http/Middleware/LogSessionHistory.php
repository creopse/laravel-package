<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Creopse\Creopse\Helpers\Constants;
use Creopse\Creopse\Helpers\IpLocation\Core\Aggregator;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class LogSessionHistory
{
    /**
     * The visit to locate once the response is sent.
     */
    private const TO_LOCATE = 'creopse.session_to_locate';

    /**
     * How long the location of an address is taken as still true.
     */
    private const LOCATION_DAYS = 30;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->recordVisit($request);
        } catch (\Exception $e) {
            // The visits are only statistics: the page matters more
        }

        return $next($request);
    }

    /**
     * Locate a new visitor. The services that do it can take seconds: the
     * visitor already has the page at this point.
     */
    public function terminate(Request $request, Response $response): void
    {
        $session = $request->attributes->get(self::TO_LOCATE);

        if (! $session instanceof UserSession) {
            return;
        }

        $request->attributes->remove(self::TO_LOCATE);

        try {
            $locationData = $this->locate((string) $session->ip_address);

            if (is_array($locationData)) {
                $session->update(['location_data' => $locationData]);
            }
        } catch (\Exception $e) {
            // Do nothing
        }
    }

    /**
     * @return array<string, mixed>|string
     */
    protected function locate(string $ip): array|string
    {
        return (new Aggregator($ip))->fetchIpLocation();
    }

    private function recordVisit(Request $request): void
    {
        $user = Auth::user();

        $lastSession = UserSession::query()
            ->when(
                $user,
                fn ($query) => $query->where('user_id', $user->getAuthIdentifier()),
                fn ($query) => $query->where('ip_address', $request->ip())
            )
            ->orderBy('id', 'desc')
            ->first();

        if ($lastSession && $lastSession->last_activity >= now()->subMinutes(Constants::USER_SESSION_DURATION)) {
            return;
        }

        $knownLocation = UserSession::where('ip_address', $request->ip())
            ->whereNotNull('location_data')
            ->where('created_at', '>=', now()->subDays(self::LOCATION_DAYS))
            ->orderBy('id', 'desc')
            ->first()
            ?->location_data;

        $session = UserSession::create([
            'user_id' => $user?->getAuthIdentifier(),
            'ip_address' => $request->ip(),
            // The column holds 255 characters: MySQL refuses a longer text
            'user_agent' => $request->userAgent() === null ? null : mb_substr($request->userAgent(), 0, 255),
            'location_data' => $knownLocation,
            'last_activity' => now(),
        ]);

        if (! $knownLocation) {
            $request->attributes->set(self::TO_LOCATE, $session);
        }
    }
}
