<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Helpers\EnvFile;
use Creopse\Creopse\Helpers\InstallationState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

class ServerController extends Controller
{
    /**
     * Check if server is up and running
     */
    public function check(): JsonResponse
    {
        return $this->sendResponse(
            [
                'app_url' => config('app.url'),
                'admin_url' => config('creopse.admin_url'),
                'session_domain' => config('session.domain'),
                'installation_required' => InstallationState::isPending(),
            ],
            ResponseStatusCode::OK,
            'Server is up and running'
        );
    }

    /**
     * Update server URLs in .env file
     */
    public function configure(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'app_url' => 'required|url|max:255',
            'admin_url' => 'required|url|max:255',
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        $configJsonPath = public_path('creopse/config.jsonc');
        $previousConfig = File::exists($configJsonPath) ? File::get($configJsonPath) : null;

        $appUrl = rtrim($request->input('app_url'), '/');
        $adminUrl = rtrim($request->input('admin_url'), '/');
        $appHost = (string) parse_url($appUrl, PHP_URL_HOST);
        $adminHost = (string) parse_url($adminUrl, PHP_URL_HOST);

        $statefulDomains = collect([
            $appHost,
            $this->authority($appUrl),
            $adminHost,
            $this->authority($adminUrl),
        ])->unique()->filter()->implode(',');

        $sessionDomain = $this->sessionDomain($appHost, $adminHost);

        try {
            // First, as it is the one that can be put back
            $this->updateConfigJsonc($configJsonPath, $appUrl);

            EnvFile::set([
                'APP_URL' => $appUrl,
                'ADMIN_URL' => $adminUrl,
                'SANCTUM_STATEFUL_DOMAINS' => $statefulDomains,
                'SESSION_DOMAIN' => $sessionDomain,
                // A browser drops a secure cookie received over http, and
                // nobody could sign in
                'SESSION_SECURE_COOKIE' => str_starts_with(strtolower($appUrl), 'https://'),
            ]);

            return $this->sendResponse(
                [
                    'app_url' => $appUrl,
                    'admin_url' => $adminUrl,
                    'sanctum_stateful_domains' => $statefulDomains,
                    'session_domain' => $sessionDomain,
                ],
                ResponseStatusCode::OK,
                'Server URLs configured successfully'
            );
        } catch (\Throwable $e) {
            $previousConfig === null
                ? File::delete($configJsonPath)
                : File::put($configJsonPath, $previousConfig);

            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Could not update server configuration. Error: '.$e->getMessage()
            );
        }
    }

    /**
     * Update config.jsonc file with new API base URL (preserves comments)
     */
    private function updateConfigJsonc(string $configPath, string $apiBaseUrl): void
    {
        if (! File::exists($configPath)) {
            // Create default config.jsonc if it doesn't exist
            $defaultConfig = <<<JSONC
{
    // API Configuration
    "apiBaseUrl": "$apiBaseUrl"
}
JSONC;
            File::put($configPath, $defaultConfig);

            return;
        }

        $content = File::get($configPath);

        // Pattern to match "apiBaseUrl": "any value"
        // Handles optional whitespace and preserves indentation
        $pattern = '/("apiBaseUrl"\s*:\s*)"[^"]*"/';
        $replacement = '$1"'.addslashes($apiBaseUrl).'"';

        if (preg_match($pattern, $content)) {
            // Update existing value
            $newContent = preg_replace($pattern, $replacement, $content);
        } else {
            // apiBaseUrl doesn't exist, we need to add it
            // Try to add it after the opening brace
            if (preg_match('/\{/', $content)) {
                $newContent = preg_replace(
                    '/(\{)\s*/',
                    "$1\n    \"apiBaseUrl\": \"".addslashes($apiBaseUrl)."\",\n",
                    $content,
                    1
                );
            } else {
                // Malformed JSON, recreate it
                $newContent = <<<JSONC
{
    "apiBaseUrl": "$apiBaseUrl"
}
JSONC;
            }
        }

        File::put($configPath, $newContent);
    }

    /**
     * Domain of the session cookie: none when the site and the panel share a
     * host, which is what suits any domain name. Otherwise the part they have
     * in common (admin.example.co.uk and www.example.co.uk -> .example.co.uk).
     */
    private function sessionDomain(string $appHost, string $adminHost): ?string
    {
        if ($appHost === $adminHost || filter_var($appHost, FILTER_VALIDATE_IP) || filter_var($adminHost, FILTER_VALIDATE_IP)) {
            return null;
        }

        $common = [];
        $app = array_reverse(explode('.', $appHost));

        foreach (array_reverse(explode('.', $adminHost)) as $i => $label) {
            if (($app[$i] ?? null) !== $label) {
                break;
            }

            array_unshift($common, $label);
        }

        // Browsers refuse a cookie for "co.uk" or "gouv.bj": two names that
        // share no more than this are two different sites
        $isPublicSuffix = count($common) === 2
            && strlen($common[1]) === 2
            && in_array($common[0], ['ac', 'asso', 'co', 'com', 'edu', 'go', 'gob', 'gouv', 'gov', 'mil', 'net', 'or', 'org'], true)
            && ! in_array(implode('.', $common), [$appHost, $adminHost], true);

        return count($common) < 2 || $isPublicSuffix ? null : '.'.implode('.', $common);
    }

    private function authority(string $url): string
    {
        $port = parse_url($url, PHP_URL_PORT);

        return parse_url($url, PHP_URL_HOST).($port ? ":{$port}" : '');
    }
}
