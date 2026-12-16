<?php

namespace Creopse\Creopse\Http\Middleware;

use Closure;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Helpers\InstallationState;
use Creopse\Creopse\Traits\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallationInProgress
{
    use ApiResponse;

    /**
     * Handle an incoming request.
     *
     * Blocks routes meant only for the installation wizard (database setup,
     * server configuration, admin creation) once the site is installed, even
     * if the lock file is (still or again) there.
     *
     * The `finalize` step runs after the administrator was created, so it only
     * requires the lock file: all it does is remove it.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $step = null): Response
    {
        $allowed = $step === 'finalize'
            ? InstallationState::lockExists()
            : InstallationState::isPending();

        if (! $allowed) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'Installation already completed.',
                ResponseErrorCode::INSTALLATION_ALREADY_COMPLETED
            );
        }

        return $next($request);
    }
}
