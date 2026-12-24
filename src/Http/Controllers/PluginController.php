<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class PluginController extends Controller
{
    // What the panel reads to load a plugin
    private const PANEL_FIELDS = [
        'id', 'name', 'description', 'version', 'pages', 'navIcon', 'indexPageName',
        'dashboard', 'settings', 'mode', 'development', 'active', 'hasBackend', 'hasFrontend',
        // Written by the build of the plugin
        'framework', 'modules', 'styles', 'needs',
    ];

    public function __construct(protected PluginManager $manager, protected PluginInstaller $installer) {}

    /**
     * List all installed plugins using backend plugin.json metadata.
     */
    public function index(): JsonResponse
    {
        return $this->sendResponse($this->installed());
    }

    /**
     * The active plugins with a part in the panel, for any account of the panel
     */
    public function active(Request $request): JsonResponse
    {
        $user = User::find($request->user()->getAuthIdentifier());

        if (! $user?->hasAdminAccess()) {
            return $this->sendResponse([]);
        }

        return $this->sendResponse(
            collect($this->installed())
                ->filter(fn (array $plugin) => $plugin['active'] && $plugin['hasFrontend'] && ! $plugin['error'])
                ->map(fn (array $plugin) => array_filter(
                    $plugin,
                    fn (string $field) => in_array($field, self::PANEL_FIELDS, true),
                    ARRAY_FILTER_USE_KEY
                ))
                ->values()
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function installed(): array
    {
        $backendPath = storage_path('plugins');
        \File::ensureDirectoryExists($backendPath);

        $pluginsData = [];

        foreach (scandir($backendPath) as $folder) {
            // The state of the plugins, and the former version of one being updated
            if (str_starts_with($folder, '.')) {
                continue;
            }

            $pluginDir = $backendPath.DIRECTORY_SEPARATOR.$folder;
            $pluginJsonPath = $pluginDir.DIRECTORY_SEPARATOR.'plugin.json';

            if (! is_dir($pluginDir) || ! file_exists($pluginJsonPath)) {
                continue;
            }

            $data = json_decode(file_get_contents($pluginJsonPath), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }

            // Sanitized id is the canonical id for all operations
            $pluginId = $this->manager->sanitizeId($data['id']);
            $data['id'] = $pluginId;
            $data['active'] = $this->manager->isActive($pluginId);
            $data['hasBackend'] = true;
            $data['hasFrontend'] = is_dir(public_path("creopse/plugins/$pluginId"));
            $data['error'] = $this->manager->errorOf($pluginId);
            $data = $this->mergeDevManifest($data);

            $pluginsData[] = $data;
        }

        return $pluginsData;
    }

    /**
     * Get a single plugin's metadata by id.
     */
    public function show(string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);
        $pluginDir = storage_path("plugins/$pluginId");
        $pluginJsonPath = $pluginDir.DIRECTORY_SEPARATOR.'plugin.json';

        if (! is_dir($pluginDir) || ! file_exists($pluginJsonPath)) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        $data = json_decode(file_get_contents($pluginJsonPath), true);
        $data['id'] = $pluginId;
        $data['active'] = $this->manager->isActive($pluginId);
        $data['hasBackend'] = true;
        $data['hasFrontend'] = is_dir(public_path("creopse/plugins/$pluginId"));
        $data['error'] = $this->manager->errorOf($pluginId);
        $data = $this->mergeDevManifest($data);

        return $this->sendResponse($data);
    }

    /**
     * Install a plugin from a ZIP archive.
     * Its backend/ goes to storage/plugins/{id}/, and its frontend/ to public/creopse/plugins/{id}/.
     */
    public function install(Request $request): JsonResponse
    {
        $request->validate(['plugin' => 'required|file|mimes:zip']);

        return $this->withArchive($request, function (string $path, array $manifest) {
            $pluginId = $this->manager->sanitizeId($manifest['id']);

            if (is_dir($this->installer->backendPath($pluginId))) {
                return $this->sendResponse('Plugin already installed.', ResponseStatusCode::CONFLICT);
            }

            $this->installer->install($pluginId, $path);

            return $this->sendResponse(['status' => 'installed', 'id' => $pluginId, 'version' => $manifest['version']]);
        });
    }

    /**
     * Update an existing plugin from a new ZIP archive. A disabled plugin stays so.
     */
    public function update(Request $request, string $pluginId): JsonResponse
    {
        $request->validate(['plugin' => 'required|file|mimes:zip']);

        $pluginId = $this->manager->sanitizeId($pluginId);

        if (! is_dir($this->installer->backendPath($pluginId))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        return $this->withArchive($request, function (string $path, array $manifest) use ($pluginId) {
            if ($this->manager->sanitizeId($manifest['id']) !== $pluginId) {
                throw new PluginException(
                    'The archive is the one of another plugin',
                    ResponseErrorCode::PLUGIN_OTHER,
                    ['id' => $manifest['id']],
                );
            }

            if ($this->manager->isActive($pluginId)) {
                $this->manager->checkDependencies($manifest);
                $this->manager->checkDependents($pluginId, $manifest['version']);
            }

            $this->installer->update($pluginId, $path);

            return $this->sendResponse(['status' => 'updated', 'id' => $pluginId, 'version' => $manifest['version']]);
        });
    }

    /**
     * Uninstall a plugin, with its tables and its permissions.
     */
    public function uninstall(string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);

        if (! is_dir($this->installer->backendPath($pluginId))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        return $this->attempt(function () use ($pluginId) {
            $this->manager->checkDependents($pluginId);
            $this->installer->uninstall($pluginId);

            return $this->sendResponse(['status' => 'uninstalled', 'id' => $pluginId]);
        });
    }

    /**
     * Enable a plugin without reinstalling it, once sure that it can run.
     */
    public function enable(string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);
        $path = $this->installer->backendPath($pluginId);

        if (! is_dir($path)) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        if ($this->manager->isActive($pluginId)) {
            return $this->sendResponse('Plugin already enabled.', ResponseStatusCode::CONFLICT);
        }

        return $this->attempt(function () use ($pluginId, $path) {
            $manifest = $this->manager->readManifest($path);
            $this->manager->checkCoreVersion($manifest);
            $this->manager->checkDependencies($manifest);
            $this->manager->checkDependencies($manifest, $this->installer->tryOut($pluginId, stays: true));

            $this->manager->setActive($pluginId, true);
            $this->installer->refresh();

            return $this->sendResponse(['status' => 'enabled', 'id' => $pluginId]);
        });
    }

    /**
     * Disable a plugin without uninstalling it.
     */
    public function disable(string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);

        if (! $this->manager->isActive($pluginId)) {
            return $this->sendResponse('Plugin already disabled.', ResponseStatusCode::CONFLICT);
        }

        return $this->attempt(function () use ($pluginId) {
            $this->manager->checkDependents($pluginId);
            $this->manager->setActive($pluginId, false);
            $this->installer->refresh();

            return $this->sendResponse(['status' => 'disabled', 'id' => $pluginId]);
        });
    }

    /**
     * @param  callable(string, array<string, mixed>): JsonResponse  $action
     */
    private function withArchive(Request $request, callable $action): JsonResponse
    {
        return $this->attempt(function () use ($request, $action) {
            [$path, $manifest] = $this->installer->open($request->file('plugin'));

            try {
                return $action($path, $manifest);
            } finally {
                \File::deleteDirectory($path);
            }
        });
    }

    /**
     * @param  callable(): JsonResponse  $action
     */
    private function attempt(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (PluginException $e) {
            if ($e->getPrevious()) {
                report($e);
            }

            return $this->sendResponse(
                $e->data,
                $e->errorCode === ResponseErrorCode::PLUGIN_MIGRATION_FAILED ? ResponseStatusCode::INTERNAL_SERVER_ERROR : ResponseStatusCode::UNPROCESSABLE_ENTITY,
                $e->getMessage(),
                $e->errorCode,
            );
        }
    }

    // -------------------------------------------------------------------------
    // Dev manifest helpers
    // -------------------------------------------------------------------------

    /**
     * A plugin under development is read from its development server, when its plugin.json
     * says where it is. The fields of the backend win over those of the manifest it gives.
     *
     * Only for an active plugin: the panel shows nothing of the others, and a server that
     * does not answer holds the request.
     */
    protected function mergeDevManifest(array $data): array
    {
        if (empty($data['frontend_dev_url']) || ! $data['active']) {
            return $data;
        }

        // A server on this machine has a certificate of its own, that nobody signed
        $host = parse_url($data['frontend_dev_url'], PHP_URL_HOST);
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || Str::endsWith((string) $host, ['.localhost', '.test']);

        try {
            $manifest = \Http::connectTimeout(1)->timeout(2)
                ->withOptions(['verify' => ! $isLocal])
                ->get(rtrim($data['frontend_dev_url'], '/').'/@creopse/manifest.json')
                ->throw()
                ->json();
        } catch (\Throwable) {
            // Its server is stopped: the built files are used, if any
            return $data;
        }

        if (! is_array($manifest) || empty($manifest['modules'])) {
            return $data;
        }

        // What was built before says nothing of the files being written
        $data = Arr::except($data, ['pages', 'navIcon', 'indexPageName', 'dashboard', 'settings', 'mode', 'development', 'framework', 'modules', 'styles', 'needs']);

        return ['hasFrontend' => true] + $data + $manifest;
    }
}
