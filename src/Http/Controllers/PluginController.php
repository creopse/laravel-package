<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\PluginManager;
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

    public function __construct(protected PluginManager $manager) {}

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
                ->filter(fn (array $plugin) => $plugin['active'] && $plugin['hasFrontend'])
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

        if (! is_dir($backendPath)) {
            mkdir($backendPath, 0755, true);
        }

        $pluginsData = [];

        foreach (array_diff(scandir($backendPath), ['..', '.', '.active.json']) as $folder) {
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
            $pluginId = $this->sanitizeId($data['id']);
            $data['id'] = $pluginId;
            $data['active'] = $this->isActive($pluginId);
            $data['hasBackend'] = true;
            $data['hasFrontend'] = is_dir(public_path("creopse/plugins/$pluginId"));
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
        $pluginId = $this->sanitizeId($pluginId);
        $pluginDir = storage_path("plugins/$pluginId");
        $pluginJsonPath = $pluginDir.DIRECTORY_SEPARATOR.'plugin.json';

        if (! is_dir($pluginDir) || ! file_exists($pluginJsonPath)) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        $data = json_decode(file_get_contents($pluginJsonPath), true);
        $data['id'] = $pluginId;
        $data['active'] = $this->isActive($pluginId);
        $data['hasBackend'] = true;
        $data['hasFrontend'] = is_dir(public_path("creopse/plugins/$pluginId"));
        $data = $this->mergeDevManifest($data);

        return $this->sendResponse($data);
    }

    /**
     * Install a plugin from a ZIP archive.
     * Extracts backend/ to storage/plugins/{id}/ and frontend/ to public/creopse/plugins/{id}/.
     * Runs plugin migrations — rolls back and cleans up on failure.
     */
    public function install(Request $request): JsonResponse
    {
        $request->validate(['plugin' => 'required|file|mimes:zip']);

        [$tmpPath, $manifest] = $this->extract($request);

        if (! $manifest) {
            return $this->refuseArchive();
        }

        $pluginId = $this->sanitizeId($manifest['id']);

        if (is_dir(storage_path("plugins/$pluginId"))) {
            \File::deleteDirectory($tmpPath);

            return $this->sendResponse('Plugin already installed.', ResponseStatusCode::CONFLICT);
        }

        // Deploy backend
        $backendSrc = "$tmpPath/backend";
        if (is_dir($backendSrc)) {
            mkdir(storage_path("plugins/$pluginId"), 0755, true);
            \File::moveDirectory($backendSrc, storage_path("plugins/$pluginId"));
        }

        // Deploy frontend
        $frontendSrc = "$tmpPath/frontend";
        if (is_dir($frontendSrc)) {
            mkdir(public_path("creopse/plugins/$pluginId"), 0755, true);
            \File::moveDirectory($frontendSrc, public_path("creopse/plugins/$pluginId"));
        }

        // Deploy plugin.json (merged manifest) to backend folder
        $pluginJsonPath = "$tmpPath/plugin.json";
        if (file_exists($pluginJsonPath)) {
            copy($pluginJsonPath, storage_path("plugins/$pluginId/plugin.json"));
        }

        \File::deleteDirectory($tmpPath);

        // Run migrations
        $migrationsPath = storage_path("plugins/$pluginId/database/migrations");

        try {
            if (is_dir($migrationsPath)) {
                $this->runPluginMigrations($migrationsPath);
            }

            // $this->activate($pluginId);
            $this->manager->loadFromPath(storage_path("plugins/$pluginId"));
        } catch (\Throwable $e) {
            report($e);

            if (is_dir($migrationsPath)) {
                $this->rollbackPluginMigrations($migrationsPath);
            }

            $this->removeFolder(storage_path("plugins/$pluginId"));
            $this->removeFolder(public_path("creopse/plugins/$pluginId"));

            return $e instanceof PluginException
                ? $this->refuseArchive($e->getMessage())
                : $this->sendResponse('Migration failed: '.$e->getMessage(), ResponseStatusCode::INTERNAL_SERVER_ERROR);
        }

        return $this->sendResponse([
            'status' => 'installed',
            'id' => $pluginId,
            'version' => $manifest['version'],
        ]);
    }

    /**
     * Update an existing plugin from a new ZIP archive.
     * Replaces both backend and frontend in place.
     */
    public function update(Request $request, string $pluginId): JsonResponse
    {
        $request->validate(['plugin' => 'required|file|mimes:zip']);

        $pluginId = $this->sanitizeId($pluginId);

        if (! is_dir(storage_path("plugins/$pluginId"))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        [$tmpPath, $manifest] = $this->extract($request);

        if (! $manifest) {
            return $this->refuseArchive();
        }

        if ($this->sanitizeId($manifest['id']) !== $pluginId) {
            \File::deleteDirectory($tmpPath);

            return $this->sendResponse(
                ['id' => $manifest['id']],
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'The archive is the one of another plugin',
                ResponseErrorCode::PLUGIN_OTHER,
            );
        }

        $backendSrc = "$tmpPath/backend";
        $backendDest = storage_path("plugins/$pluginId");
        $frontendSrc = "$tmpPath/frontend";
        $frontendDest = public_path("creopse/plugins/$pluginId");
        $backendBackup = storage_path("plugins/{$pluginId}_backup");
        $frontendBackup = public_path("creopse/plugins/{$pluginId}_backup");

        // Back up existing versions before replacing
        if (is_dir($backendDest)) {
            \File::copyDirectory($backendDest, $backendBackup);
        }
        if (is_dir($frontendDest)) {
            \File::copyDirectory($frontendDest, $frontendBackup);
        }

        // Replace backend
        if (is_dir($backendSrc)) {
            $this->removeFolder($backendDest);
            \File::moveDirectory($backendSrc, $backendDest);
        }

        // Replace frontend
        if (is_dir($frontendSrc)) {
            $this->removeFolder($frontendDest);
            \File::moveDirectory($frontendSrc, $frontendDest);
        }

        // Replace plugin.json (merged manifest)
        $pluginJsonPath = "$tmpPath/plugin.json";
        if (file_exists($pluginJsonPath)) {
            copy($pluginJsonPath, storage_path("plugins/$pluginId/plugin.json"));
        }

        \File::deleteDirectory($tmpPath);

        // Run migrations — restore backup on failure
        $migrationsPath = storage_path("plugins/$pluginId/database/migrations");

        try {
            if (is_dir($migrationsPath)) {
                $this->runPluginMigrations($migrationsPath);
            }

            $this->manager->loadFromPath(storage_path("plugins/$pluginId"));
        } catch (\Throwable $e) {
            report($e);

            $this->removeFolder($backendDest);
            $this->removeFolder($frontendDest);
            if (is_dir($backendBackup)) {
                \File::moveDirectory($backendBackup, $backendDest);
            }
            if (is_dir($frontendBackup)) {
                \File::moveDirectory($frontendBackup, $frontendDest);
            }
            \File::deleteDirectory($backendBackup);
            \File::deleteDirectory($frontendBackup);

            return $e instanceof PluginException
                ? $this->refuseArchive($e->getMessage())
                : $this->sendResponse('Migration failed: '.$e->getMessage(), ResponseStatusCode::INTERNAL_SERVER_ERROR);
        }

        // Clean up backups after successful update
        \File::deleteDirectory($backendBackup);
        \File::deleteDirectory($frontendBackup);

        $this->activate($pluginId);

        return $this->sendResponse([
            'status' => 'updated',
            'id' => $pluginId,
            'version' => $manifest['version'],
        ]);
    }

    /**
     * The folder of a plugin being written is often a link to its sources, which stay.
     */
    private function removeFolder(string $path): void
    {
        is_link($path) ? unlink($path) : \File::deleteDirectory($path);
    }

    /**
     * Uninstall a plugin.
     * Rolls back all plugin migrations before removing files.
     */
    public function uninstall(string $pluginId): JsonResponse
    {
        $pluginId = $this->sanitizeId($pluginId);
        $backendPath = storage_path("plugins/$pluginId");
        $frontendPath = public_path("creopse/plugins/$pluginId");

        if (! is_dir($backendPath)) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        // Rollback all plugin migrations before touching the files
        $migrationsPath = "$backendPath/database/migrations";

        if (is_dir($migrationsPath)) {
            try {
                $this->rollbackPluginMigrations($migrationsPath);
            } catch (\Throwable $e) {
                return $this->sendResponse('Migration rollback failed: '.$e->getMessage(), ResponseStatusCode::INTERNAL_SERVER_ERROR);
            }
        }

        $this->removeFolder($backendPath);
        if (is_dir($frontendPath)) {
            $this->removeFolder($frontendPath);
        }

        $this->deactivate($pluginId);

        return $this->sendResponse([
            'status' => 'uninstalled',
            'id' => $pluginId,
        ]);
    }

    /**
     * Enable a plugin without reinstalling it.
     */
    public function enable(string $pluginId): JsonResponse
    {
        $pluginId = $this->sanitizeId($pluginId);

        if (! is_dir(storage_path("plugins/$pluginId"))) {
            return $this->sendResponse('Plugin not found.', ResponseStatusCode::NOT_FOUND);
        }

        if ($this->isActive($pluginId)) {
            return $this->sendResponse('Plugin already enabled.', ResponseStatusCode::CONFLICT);
        }

        $this->activate($pluginId);

        return $this->sendResponse(['status' => 'enabled', 'id' => $pluginId]);
    }

    /**
     * Disable a plugin without uninstalling it.
     */
    public function disable(string $pluginId): JsonResponse
    {
        $pluginId = $this->sanitizeId($pluginId);

        if (! $this->isActive($pluginId)) {
            return $this->sendResponse('Plugin already disabled.', ResponseStatusCode::CONFLICT);
        }

        $this->deactivate($pluginId);

        return $this->sendResponse(['status' => 'disabled', 'id' => $pluginId]);
    }

    /**
     * @return array{0: string, 1: ?array<string, mixed>} the folder, and no manifest when the archive is not a plugin
     */
    private function extract(Request $request): array
    {
        $path = storage_path('tmp/plugin_'.uniqid());
        $archive = new \ZipArchive;

        if ($archive->open($request->file('plugin')->getPathname()) !== true) {
            return [$path, null];
        }

        $archive->extractTo($path);
        $archive->close();

        try {
            $manifest = $this->manager->readManifest($path);

            if ($this->sanitizeId($manifest['id']) !== '' && is_dir("$path/backend")) {
                return [$path, $manifest];
            }
        } catch (PluginException) {
            // Said by the answer
        }

        \File::deleteDirectory($path);

        return [$path, null];
    }

    private function refuseArchive(string $message = 'The archive is not a plugin'): JsonResponse
    {
        return $this->sendResponse(null, ResponseStatusCode::UNPROCESSABLE_ENTITY, $message, ResponseErrorCode::PLUGIN_INVALID);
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

    // -------------------------------------------------------------------------
    // Migration helpers
    // -------------------------------------------------------------------------

    protected function runPluginMigrations(string $migrationsPath): void
    {
        \Artisan::call('migrate', [
            '--path' => $this->relativeMigrationsPath($migrationsPath),
            '--force' => true,
        ]);
    }

    /**
     * Undo every migration of the plugin that ran, and only these. `migrate:rollback`
     * looks at the last ones of the whole site: it left the tables of a plugin
     * as soon as something else had been installed after it.
     */
    protected function rollbackPluginMigrations(string $migrationsPath): void
    {
        $migrator = app('migrator');

        if ($migrator->repositoryExists()) {
            $migrator->reset([$migrationsPath]);
        }
    }

    /**
     * Artisan expects a path relative to the Laravel base path.
     */
    protected function relativeMigrationsPath(string $absolutePath): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $absolutePath);
    }

    // -------------------------------------------------------------------------
    // Active state helpers
    // -------------------------------------------------------------------------

    /**
     * Active state is persisted in storage/plugins/.active.json —
     * a simple map of plugin id => bool, readable without booting the plugin.
     */
    protected function getActiveState(): array
    {
        $path = storage_path('plugins/.active.json');
        if (! file_exists($path)) {
            return [];
        }

        return json_decode(file_get_contents($path), true) ?? [];
    }

    protected function saveActiveState(array $state): void
    {
        if (! is_dir(storage_path('plugins'))) {
            mkdir(storage_path('plugins'), 0755, true);
        }
        file_put_contents(storage_path('plugins/.active.json'), json_encode($state, JSON_PRETTY_PRINT));
    }

    protected function isActive(string $pluginId): bool
    {
        return $this->getActiveState()[$pluginId] ?? false;
    }

    protected function activate(string $pluginId): void
    {
        $state = $this->getActiveState();
        $state[$pluginId] = true;
        $this->saveActiveState($state);
    }

    protected function deactivate(string $pluginId): void
    {
        $state = $this->getActiveState();
        $state[$pluginId] = false;
        $this->saveActiveState($state);
    }

    // -------------------------------------------------------------------------

    protected function sanitizeId(string $id): string
    {
        return str_replace('/', '-', preg_replace('/[^a-z0-9\/\-]/', '', $id));
    }
}
