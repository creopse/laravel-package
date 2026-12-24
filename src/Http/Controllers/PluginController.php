<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;
use Creopse\Creopse\Services\PluginSettings;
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
        'framework', 'modules', 'styles', 'needs', 'devUrl',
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
                ->filter(fn (array $plugin) => $plugin['active'] && ($plugin['hasFrontend'] || ! empty($plugin['settings']['fields'])) && ! $plugin['error'])
                ->map(fn (array $plugin) => array_filter(
                    $this->withinRightsOf($user, $plugin),
                    fn (string $field) => in_array($field, self::PANEL_FIELDS, true),
                    ARRAY_FILTER_USE_KEY
                ))
                ->values()
        );
    }

    /**
     * Leave out what the account may not open. A page that names no permission is for those
     * who manage the content.
     *
     * @param  array<string, mixed>  $plugin
     * @return array<string, mixed>
     */
    private function withinRightsOf(User $user, array $plugin): array
    {
        $isOpen = fn (?array $part, ?PermissionList $default) => ! ($permissions = (array) ($part['permission'] ?? $default?->value))
            || $user->canAny($permissions);

        [$shown, $hidden] = collect($plugin['pages'] ?? [])
            ->partition(fn (array $page) => $isOpen($page, PermissionList::MANAGE_CONTENT));
        $modules = $hidden->map(fn (array $page) => './'.$page['name']);

        if (! $isOpen($plugin['dashboard'] ?? null, null)) {
            $modules->push('./PluginDashboard');
        }

        if (! $isOpen($plugin['settings'] ?? null, PermissionList::MANAGE_APP_SETTINGS)) {
            $modules->push('./PluginSettings');
            unset($plugin['settings']);
        }

        return ['pages' => $shown->values()->all(), 'modules' => Arr::except($plugin['modules'] ?? [], $modules->all())] + $plugin;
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

            $pluginsData[] = $this->describe($folder, $pluginJsonPath);
        }

        return $pluginsData;
    }

    /**
     * A plugin.json that lacks something still gives a line in the list: the panel
     * has to show what is wrong, and to let the plugin be disabled or removed.
     *
     * @return array<string, mixed>
     */
    private function describe(string $folder, string $pluginJsonPath): array
    {
        $data = json_decode((string) file_get_contents($pluginJsonPath), true);
        $data = is_array($data) ? $data : [];
        $data['id'] = ($data['id'] ?? '') ?: $folder;
        $data['name'] = ($data['name'] ?? '') ?: $folder;
        $data['version'] ??= '';

        // Sanitized id is the canonical id for all operations
        $id = $data['id'] = $this->manager->sanitizeId($data['id']);
        $built = $this->installer->frontendPath($id);

        $data['active'] = $this->manager->isActive($id);
        $data['hasBackend'] = true;
        $data['hasFrontend'] = is_dir($built);
        $data['error'] = $this->manager->errorOf($id);

        // An archive has both in its plugin.json. A folder that is linked has not
        if (empty($data['modules']) && is_file("$built/manifest.json")) {
            $data += json_decode((string) file_get_contents("$built/manifest.json"), true) ?? [];
        }

        return $this->mergeDevManifest($data);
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

        return $this->sendResponse($this->describe($pluginId, $pluginJsonPath));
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
     * Uninstall a plugin, with its tables, its settings and its permissions unless
     * `keep_data` asks to leave them.
     */
    public function uninstall(Request $request, string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);

        if (! is_dir($this->installer->backendPath($pluginId))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        return $this->attempt(function () use ($request, $pluginId) {
            $this->installer->uninstall($pluginId, $request->boolean('keep_data'));

            return $this->sendResponse(['status' => 'uninstalled', 'id' => $pluginId]);
        });
    }

    /**
     * Enable a plugin without reinstalling it, once sure that it can run.
     */
    public function enable(string $pluginId): JsonResponse
    {
        $pluginId = $this->manager->sanitizeId($pluginId);

        if (! is_dir($this->installer->backendPath($pluginId))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        if ($this->manager->isActive($pluginId)) {
            return $this->sendResponse('Plugin already enabled.', ResponseStatusCode::CONFLICT);
        }

        return $this->attempt(function () use ($pluginId) {
            $this->installer->enable($pluginId);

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
            $this->installer->disable($pluginId);

            return $this->sendResponse(['status' => 'disabled', 'id' => $pluginId]);
        });
    }

    /**
     * The settings that a plugin declares in its plugin.json, with their values.
     */
    public function settings(Request $request, PluginSettings $settings, string $pluginId): JsonResponse
    {
        $this->authorizeSettings($request, $pluginId);

        return $this->sendResponse($settings->forPanel($pluginId));
    }

    /**
     * Store the settings of a plugin. Those left out stay as they are.
     */
    public function saveSettings(Request $request, PluginSettings $settings, string $pluginId): JsonResponse
    {
        $this->authorizeSettings($request, $pluginId);
        // A list: the names of the settings must not be changed as the keys of a request are
        $request->validate(['values' => 'required|array', 'values.*.key' => 'required|string']);

        $settings->save($pluginId, array_column($request->input('values'), 'value', 'key'));

        return $this->sendResponse($settings->forPanel($pluginId));
    }

    /**
     * For those who change the settings of the site, or who have the permission that the
     * plugin asks for instead.
     */
    private function authorizeSettings(Request $request, string $pluginId): void
    {
        $settings = $this->manager->manifestOf($pluginId)['settings'] ?? [];

        abort_if(empty($settings['fields']) || ! $this->manager->isActive($pluginId), ResponseStatusCode::NOT_FOUND->value);
        abort_unless(
            $request->user()->canAny((array) ($settings['permission'] ?? PermissionList::MANAGE_APP_SETTINGS->value)),
            ResponseStatusCode::FORBIDDEN->value,
        );
    }

    /**
     * @param  callable(string, array<string, mixed>): JsonResponse  $action
     */
    private function withArchive(Request $request, callable $action): JsonResponse
    {
        return $this->attempt(function () use ($request, $action) {
            [$path, $manifest] = $this->installer->open($request->file('plugin')->getPathname());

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
     * A plugin under development is read from its development server, while it runs. The fields of the backend win over those of the manifest it gives.
     *
     * Only for an active plugin: the panel shows nothing of the others, and a server that
     * does not answer holds the request.
     */
    protected function mergeDevManifest(array $data): array
    {
        if (! $data['active'] || ! $url = $this->devServer($data)) {
            return $data;
        }

        // A server on this machine has a certificate of its own, that nobody signed
        $host = parse_url($url, PHP_URL_HOST);
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || Str::endsWith((string) $host, ['.localhost', '.test']);

        try {
            $manifest = \Http::connectTimeout(1)->timeout(2)
                ->withOptions(['verify' => ! $isLocal])
                ->get(rtrim($url, '/').'/@creopse/manifest.json')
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

        return ['hasFrontend' => true, 'devUrl' => rtrim($url, '/').'/'] + $data + $manifest;
    }

    /**
     * Written by the development server in the folder of the plugin, as Laravel does for
     * the site. One on another machine is given in the plugin.json.
     *
     * @param  array<string, mixed>  $data
     */
    private function devServer(array $data): ?string
    {
        $file = $this->installer->backendPath($data['id']).'/.hot';

        return (is_file($file) ? trim((string) file_get_contents($file)) : null) ?: $data['frontend_dev_url'] ?? null;
    }
}
