<?php

namespace Creopse\Creopse;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Creopse\Creopse\Contracts\PluginInterface;
use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\Http\Middleware\EnsureAccountIsActive;
use Creopse\Creopse\Services\PluginSettings;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PluginManager
{
    /** @var array<string, PluginInterface> */
    protected array $plugins = [];

    /** @var array<string, string> the version of each registered plugin, by folder name */
    protected array $versions = [];

    /** @var array<string, array<string, mixed>> */
    protected array $manifests = [];

    /** @var array<string, string> why a plugin did not start in this process, by folder name */
    protected array $failures = [];

    /** @var array<string, string[]> names declared through registerPermissions(), by folder name */
    protected array $registeredPermissions = [];

    /** @var array<string, list<callable>> what each plugin adds to the search of the panel, by folder name */
    protected array $searches = [];

    /** The plugin whose code is running, by folder name */
    protected ?string $running = null;

    protected bool $watching = false;

    /** The plugin being tried goes away if it breaks */
    protected bool $trying = false;

    protected ClassLoader $autoloader;

    public function __construct(protected Application $app)
    {
        $this->autoloader = require base_path('vendor/autoload.php');
    }

    // -------------------------------------------------------------------------
    // Discovery & Loading
    // -------------------------------------------------------------------------

    /**
     * Scan storage/plugins/ and load every installed and active plugin, those that
     * others depend on first. A plugin that cannot be loaded is left out.
     */
    public function discoverAll(): void
    {
        /** @var array<string, array{0: string, 1: array<string, mixed>}> $found */
        $found = [];

        foreach (glob(storage_path('plugins/*/plugin.json')) ?: [] as $manifestPath) {
            $path = dirname($manifestPath);

            $this->guard(basename($path), function () use ($path, &$found) {
                try {
                    $manifest = $this->readManifest($path);
                } catch (PluginException $e) {
                    // A disabled plugin does not run: its file is nobody's problem
                    if (! $this->isActive(basename($path))) {
                        return;
                    }

                    throw $e;
                }

                $id = $this->sanitizeId($manifest['id']);

                if (! $this->isActive($id)) {
                    return;
                }

                $this->checkCoreVersion($manifest);
                $found[$id] = [$path, $manifest];
            });
        }

        // All of them before any class is read: one may extend a class of another
        foreach ($found as $id => [$path, $manifest]) {
            if (! $this->guard($id, fn () => $this->registerAutoloader($path, $manifest))) {
                unset($found[$id]);
            }
        }

        $waiting = [];

        foreach ($found as $id => [$path, $manifest]) {
            $this->guard($id, function () use ($id, $path, $manifest, &$waiting) {
                $waiting[$id] = $this->instantiate($path, $manifest);
            });
        }

        while ($waiting) {
            $ready = array_filter($waiting, fn (PluginInterface $plugin, string $id) => ! array_intersect(
                array_keys($this->dependencies($found[$id][1], $plugin)),
                array_keys($waiting),
            ), ARRAY_FILTER_USE_BOTH);

            foreach ($ready ?: $waiting as $id => $plugin) {
                $this->guard($id, fn () => $this->register($plugin, $found[$id][1]));
                unset($waiting[$id]);
            }
        }
    }

    public function loadFromPath(string $pluginPath): void
    {
        $manifest = $this->readManifest($pluginPath);

        $this->registerAutoloader($pluginPath, $manifest);
        $this->register($this->instantiate($pluginPath, $manifest), $manifest);
    }

    /**
     * Read the class of a plugin that does not run yet, to know whether it can.
     *
     * @param  bool  $stays  whether to keep the error with the plugin when PHP stops there
     *
     * @throws PluginException
     */
    public function tryOut(string $pluginPath, bool $stays = false): PluginInterface
    {
        $manifest = $this->readManifest($pluginPath);
        $plugin = null;
        $this->trying = ! $stays;

        $this->guard($this->sanitizeId($manifest['id']), function () use ($pluginPath, $manifest, &$plugin) {
            $this->registerAutoloader($pluginPath, $manifest);
            $plugin = $this->instantiate($pluginPath, $manifest);
        }, rethrow: true);

        $this->trying = false;

        return $plugin;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    protected function instantiate(string $pluginPath, array $manifest): PluginInterface
    {
        $pluginClass = $manifest['plugin'];

        // Looked for in the files: after an update, PHP still holds the class of the former version
        if (! $this->hasClassFile($pluginPath, $manifest) || ! class_exists($pluginClass)) {
            throw new PluginException("Class [$pluginClass] not found in [$pluginPath].");
        }

        $plugin = new $pluginClass;

        if (! $plugin instanceof PluginInterface) {
            throw new PluginException("[$pluginClass] must implement PluginInterface.");
        }

        return $plugin;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    protected function hasClassFile(string $pluginPath, array $manifest): bool
    {
        $class = ltrim($manifest['plugin'], '\\');

        foreach ($manifest['autoload']['psr-4'] ?? [] as $namespace => $path) {
            $file = rtrim("$pluginPath/$path", '/').'/'.str_replace('\\', '/', substr($class, strlen($namespace))).'.php';

            if (str_starts_with($class, $namespace) && is_file($file)) {
                return true;
            }
        }

        // Its own autoloader may know the class
        return is_file("$pluginPath/vendor/autoload.php");
    }

    // -------------------------------------------------------------------------
    // Register & Boot
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $manifest
     */
    public function register(PluginInterface $plugin, array $manifest = []): void
    {
        $this->checkDependencies($manifest, $plugin);

        $this->plugins[$plugin->getId()] = $plugin;
        $this->versions[$this->sanitizeId($plugin->getId())] = $manifest['version'] ?? $plugin->getVersion();
        $this->manifests[$this->sanitizeId($plugin->getId())] = $manifest;
    }

    public function bootAll(): void
    {
        foreach ($this->plugins as $plugin) {
            $this->guard($this->sanitizeId($plugin->getId()), fn () => $plugin->boot($this));
        }
    }

    /**
     * Run the code of a plugin: one that breaks must not take the site down.
     *
     * An exception leaves it out of this request. PHP cannot recover from some errors,
     * such as a method missing from a class: the request is lost, and the plugin is
     * disabled so that the next one is not.
     */
    protected function guard(string $id, callable $code, bool $rethrow = false, bool $starting = true): bool
    {
        if (! $this->watching) {
            $this->watching = true;
            register_shutdown_function(fn () => $this->disableAfterCrash());
        }

        $router = $this->app->make('router');
        $groups = $router->getGroupStack();
        $before = $this->running;
        $this->running = $id;

        try {
            $code();

            return true;
        } catch (\Throwable $e) {
            // The routes of the site would else be added to the group the plugin was in
            (function () use ($groups) {
                $this->groupStack = $groups;
            })->call($router);

            if ($rethrow) {
                throw $e;
            }

            // Once it runs, an error says nothing of the plugin as a whole
            if ($starting) {
                $this->failures[$id] = $e->getMessage();
                $this->reportOnce($id, $e);
            } else {
                report($e);
            }

            return false;
        } finally {
            $this->running = $before;
        }
    }

    /**
     * A plugin that cannot start fails at every request. The log gets the same error
     * once a day, or at once when the plugin changed since.
     */
    protected function reportOnce(string $id, \Throwable $e): void
    {
        try {
            $manifest = storage_path("plugins/$id/plugin.json");
            $error = md5(implode('|', [$e::class, $e->getMessage(), $e->getFile(), $e->getLine(), is_file($manifest) ? filemtime($manifest) : 0]));
            $reported = array_filter($this->readData('.reported.json'), fn (array $last) => $last['at'] > time() - 86400);

            if (($reported[$id]['error'] ?? null) === $error) {
                return;
            }

            $this->writeData('.reported.json', [$id => ['error' => $error, 'at' => time()]] + $reported);
        } catch (\Throwable) {
            // Without a place to remember it, an error too many is better than a lost one
        }

        report($e);
    }

    protected function disableAfterCrash(): void
    {
        if ($this->running === null || $this->trying) {
            return;
        }

        $this->setActive($this->running, false);
        $this->writeData('.errors.json', [$this->running => error_get_last()['message'] ?? 'The plugin stopped the request.']
            + $this->readData('.errors.json'));
    }

    // -------------------------------------------------------------------------
    // State
    // -------------------------------------------------------------------------

    /**
     * Kept in storage/plugins/.active.json, by folder name, so that it is known
     * without running any plugin.
     */
    public function isActive(string $id): bool
    {
        $state = $this->readData('.active.json');

        return ! empty($state[$this->sanitizeId($id)]) || ! empty($state[$id]);
    }

    public function setActive(string $id, bool $active): void
    {
        $this->writeData('.active.json', [$this->sanitizeId($id) => $active] + $this->readData('.active.json'));

        if ($active) {
            $this->forgetError($id);
        }
    }

    /**
     * Why a plugin does not run although it is active, or why it was disabled.
     */
    public function errorOf(string $id): ?string
    {
        $id = $this->sanitizeId($id);

        return $this->failures[$id] ?? $this->readData('.errors.json')[$id] ?? null;
    }

    public function forgetError(string $id): void
    {
        $errors = $this->readData('.errors.json');

        if (isset($errors[$this->sanitizeId($id)])) {
            unset($errors[$this->sanitizeId($id)]);
            $this->writeData('.errors.json', $errors);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function readData(string $file): array
    {
        $path = storage_path("plugins/$file");

        return is_file($path) ? json_decode(file_get_contents($path), true) ?? [] : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function writeData(string $file, array $data): void
    {
        File::ensureDirectoryExists(storage_path('plugins'));

        // In one go: another request never reads half a file
        File::replace(storage_path("plugins/$file"), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    // -------------------------------------------------------------------------
    // API exposed to plugins
    // -------------------------------------------------------------------------

    /**
     * The routes get the limit of requests of Creopse, and refuse a disabled account
     * as soon as they ask for one with `auth`.
     */
    public function registerRoutes(string $path): void
    {
        $this->whenBooted(
            fn () => \Route::middleware(['api', 'throttle:creopse-api', EnsureAccountIsActive::class])->prefix('api')->group($path)
        );
    }

    /**
     * Pages of the site, or the answer to another service. They have the session of the
     * visitor and, as in any site made with Laravel, need its token to send a form.
     */
    public function registerWebRoutes(string $path): void
    {
        $this->whenBooted(fn () => \Route::middleware('web')->group($path));
    }

    /**
     * The views in a folder, as `view('namespace::name')`.
     */
    public function registerViews(string $namespace, string $path): void
    {
        $this->whenResolved('view', fn ($views) => $views->addNamespace($namespace, $path));
    }

    /**
     * The texts in a folder, as `__('namespace::file.key')`.
     */
    public function registerTranslations(string $namespace, string $path): void
    {
        $this->whenResolved('translator', fn ($translator) => $translator->addNamespace($namespace, $path));
    }

    /**
     * Commands of `php artisan`.
     *
     * @param  array<int, class-string<Command>>  $commands
     */
    public function registerCommands(array $commands): void
    {
        $id = $this->running;

        Artisan::starting(function (Artisan $artisan) use ($id, $commands): void {
            $id === null
                ? $artisan->resolveCommands($commands)
                : $this->guard($id, fn () => $artisan->resolveCommands($commands));
        });
    }

    /**
     * Tasks to run at given times: `$manager->schedule(fn (Schedule $schedule) => ...)`.
     * As those of Creopse, they need the scheduler of the server.
     *
     * @param  callable(Schedule): mixed  $tasks
     */
    public function schedule(callable $tasks): void
    {
        if ($this->app->runningInConsole()) {
            $this->whenBooted(fn () => $tasks($this->app->make(Schedule::class)));
        }
    }

    /**
     * Add results to the search of the panel. The callback gets what is looked for and the
     * account that looks, whose rights it must check, and gives a list of:
     * ['title' => text or one for each language, 'path' => '/orders?id=3',
     *  'description' => optional, 'icon' => optional name from icones.js.org].
     *
     * @param  callable(string, Authorizable): iterable<array<string, mixed>>  $search
     */
    public function registerSearch(callable $search): void
    {
        $this->searches[$this->running ?? ''][] = $search;
    }

    /**
     * The value of a setting declared in the plugin.json of a plugin.
     */
    public function setting(string $id, string $key, mixed $default = null): mixed
    {
        return $this->app->make(PluginSettings::class)->get($id, $key, $default);
    }

    public function registerMigrations(string $path): void
    {
        $this->whenResolved('migrator', fn ($migrator) => $migrator->path($path));
    }

    public function registerConfig(string $key, string $path): void
    {
        $this->app->make('config')->set($key, require $path);
    }

    /**
     * Run code when something happens. An error there is only reported: what the user was
     * doing goes on. An answer meant for them, such as a refused value, still reaches them.
     *
     * @param  callable|class-string|array{class-string, string}  $listener  a function, or a class with a
     *                                                                       `handle` method, which may wait in the queue
     */
    public function addHook(string $event, callable|string|array $listener): void
    {
        $listener = $this->app->make('events')->makeListener($listener);

        \Event::listen($event, function (...$arguments) use ($event, $listener) {
            try {
                return $listener($event, $arguments);
            } catch (ValidationException|HttpExceptionInterface|HttpResponseException $e) {
                throw $e;
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * What the plugins find, for the search of the panel.
     *
     * @return list<array{plugin: string, title: mixed, path: string, description: mixed, icon: string|null}>
     */
    public function search(string $query, Authorizable $user, int $limit = 5): array
    {
        $results = [];

        foreach ($this->searches as $id => $searches) {
            $found = [];

            foreach ($searches as $search) {
                $this->guard($id, function () use ($id, $search, $query, $user, $limit, &$found) {
                    foreach ($search($query, $user) as $result) {
                        if (count($found) >= $limit) {
                            return;
                        }

                        $found[] = [
                            'plugin' => $id,
                            'title' => $result['title'],
                            // One of its pages, whose addresses start with its name
                            'path' => "/$id/".ltrim((string) $result['path'], '/'),
                            'description' => $result['description'] ?? null,
                            'icon' => $result['icon'] ?? null,
                        ];
                    }
                }, starting: false);
            }

            array_push($results, ...$found);
        }

        return $results;
    }

    /**
     * Let a plugin declare its own named permissions, synced into the same
     * spatie/laravel-permission table as the core's (same `admin` guard as
     * PermissionList - see UserRole::defaultPermissions()), so a plugin route
     * can be protected with the standard `permission:vendor.some-permission`
     * middleware and the permission shows up in GET /permissions and the
     * Roles screen exactly like a core one.
     *
     * Each entry: ['name' => 'vendor.some-permission', 'display_name' => ..., 'description' => ...].
     * Deferred to `booted()` since it needs the database, which isn't
     * guaranteed to be migrated yet while plugins are being registered.
     *
     * @param  array<int, array{name: string, display_name?: string, description?: string}>  $permissions
     */
    public function registerPermissions(array $permissions): void
    {
        $id = $this->running ?? '';

        foreach ($permissions as $permission) {
            $this->registeredPermissions[$id][] = $permission['name'];
        }

        $this->whenBooted(function () use ($id, $permissions) {
            $guard = AccessGuard::ADMIN->value;

            try {
                // Kept in the cache by the package of the permissions
                $known = $this->app[PermissionRegistrar::class]->getPermissions(['guard_name' => $guard])->pluck('name')->all();
            } catch (QueryException) {
                // The site is not installed yet
                return;
            }

            $created = [];

            foreach ($permissions as $permission) {
                if (in_array($permission['name'], $known, true)) {
                    continue;
                }

                $model = Permission::firstOrCreate(
                    ['name' => $permission['name'], 'guard_name' => $guard],
                    [
                        'display_name' => $permission['display_name'] ?? $permission['name'],
                        'description' => $permission['description'] ?? null,
                    ]
                );

                if ($model->wasRecentlyCreated) {
                    $created[] = $permission['name'];
                }
            }

            // It has them all, and gives them to the others
            if ($created) {
                Role::where(['name' => UserRole::SUPER_ADMIN->value, 'guard_name' => $guard])->first()?->givePermissionTo($created);
            }

            if ($created && $id !== '') {
                $owned = $this->readData('.permissions.json');
                $owned[$id] = array_values(array_unique([...$owned[$id] ?? [], ...$created]));
                $this->writeData('.permissions.json', $owned);
            }
        });
    }

    /**
     * Delete the permissions a plugin brought, unless something else uses them.
     */
    public function removePermissions(string $id): void
    {
        $id = $this->sanitizeId($id);
        $owned = $this->readData('.permissions.json');
        $names = $owned[$id] ?? [];

        if (! $names) {
            return;
        }

        unset($owned[$id]);

        $others = collect($this->registeredPermissions)->except($id)->flatten()
            ->merge(collect($owned)->flatten())
            ->merge(array_column(PermissionList::cases(), 'value'));

        Permission::where('guard_name', AccessGuard::ADMIN->value)
            ->whereIn('name', collect($names)->diff($others))
            ->get()
            ->each(fn (Permission $permission) => $permission->delete());

        $this->writeData('.permissions.json', $owned);
    }

    /**
     * Run a part of the start of a plugin once the application is ready.
     */
    protected function whenBooted(callable $code): void
    {
        $id = $this->running;

        $this->app->booted(fn () => $id === null ? $code() : $this->guard($id, $code));
    }

    /**
     * Give something to a service of Laravel, now if it is already used.
     */
    protected function whenResolved(string $service, callable $code): void
    {
        $this->app->afterResolving($service, $code);

        if ($this->app->resolved($service)) {
            $code($this->app->make($service));
        }
    }

    // -------------------------------------------------------------------------
    // Autoloading
    // -------------------------------------------------------------------------

    protected function registerAutoloader(string $pluginPath, array $manifest): void
    {
        // Plugin PSR-4
        foreach ($manifest['autoload']['psr-4'] ?? [] as $namespace => $path) {
            $this->autoloader->addPsr4($namespace, "$pluginPath/$path");
        }

        // Bundled vendor (scoped with PHP-Scoper)
        $vendorAutoload = "$pluginPath/vendor/autoload.php";
        if (file_exists($vendorAutoload)) {
            require_once $vendorAutoload;
        }
    }

    // -------------------------------------------------------------------------
    // Requirements
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $manifest
     *
     * @throws PluginException
     */
    public function checkCoreVersion(array $manifest): void
    {
        $needs = $manifest['extra']['min-core-version'] ?? null;
        $current = $this->coreVersion();

        if ($needs && $current && ! $this->satisfies($current, ">=$needs")) {
            throw new PluginException(
                "It needs Creopse $needs, this site has $current.",
                ResponseErrorCode::PLUGIN_NEEDS_CORE,
                ['needs' => $needs, 'current' => $current],
            );
        }
    }

    /**
     * The version of Creopse, or null for one taken from a branch.
     */
    public function coreVersion(): ?string
    {
        $version = InstalledVersions::isInstalled('creopse/creopse') ? InstalledVersions::getPrettyVersion('creopse/creopse') : null;

        return $version && preg_match('/^v?\d+\.\d+/', $version) ? ltrim($version, 'v') : null;
    }

    /**
     * Every plugin it depends on must run, in a version that suits it.
     *
     * @param  array<string, mixed>  $manifest
     *
     * @throws PluginException
     */
    public function checkDependencies(array $manifest, ?PluginInterface $plugin = null): void
    {
        foreach ($this->dependencies($manifest, $plugin) as $id => $needs) {
            $found = $this->versions[$id] ?? null;

            if ($found === null || ! $this->satisfies($found, $needs)) {
                throw new PluginException(
                    "It needs the plugin [$id] $needs, ".($found === null ? 'which does not run.' : "$found is installed."),
                    ResponseErrorCode::PLUGIN_NEEDS,
                    ['id' => $id, 'needs' => $needs, 'found' => $found],
                );
            }
        }
    }

    /**
     * The running plugins would no longer work without this one, or with this version of it.
     *
     * @throws PluginException
     */
    public function checkDependents(string $id, ?string $version = null): void
    {
        $id = $this->sanitizeId($id);
        $broken = [];

        foreach ($this->plugins as $plugin) {
            $dependent = $this->sanitizeId($plugin->getId());
            $needs = $this->dependencies($this->manifestOf($dependent), $plugin)[$id] ?? null;

            if ($needs !== null && $dependent !== $id && ($version === null || ! $this->satisfies($version, $needs))) {
                $broken[] = $dependent;
            }
        }

        if ($broken) {
            throw new PluginException(
                'Other plugins need it: '.implode(', ', $broken).'.',
                ResponseErrorCode::PLUGIN_NEEDED_BY,
                ['plugins' => $broken],
            );
        }
    }

    /**
     * What plugin.json and the class of a plugin ask for, by folder name.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, string>
     */
    protected function dependencies(array $manifest, ?PluginInterface $plugin = null): array
    {
        $dependencies = [];

        foreach (($manifest['dependencies'] ?? []) + ($plugin?->getDependencies() ?? []) as $id => $needs) {
            $dependencies[$this->sanitizeId($id)] = $needs ?: '*';
        }

        return $dependencies;
    }

    protected function satisfies(string $version, string $constraint): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (\UnexpectedValueException $e) {
            throw new PluginException("[$constraint] or [$version] is not a version.", previous: $e);
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function hasPlugin(string $id): bool
    {
        return isset($this->plugins[$id]);
    }

    public function getAll(): array
    {
        return $this->plugins;
    }

    /**
     * Permission names declared by the plugins booted in this process, and
     * those that the installed ones brought, even while they are disabled.
     *
     * @return string[]
     */
    public function getRegisteredPermissions(): array
    {
        return array_values(array_unique(array_merge(
            ...array_values($this->registeredPermissions),
            ...array_values($this->readData('.permissions.json')),
        )));
    }

    public function readManifest(string $pluginPath): array
    {
        $path = "$pluginPath/plugin.json";

        if (! file_exists($path)) {
            throw new PluginException("No plugin.json found in [$pluginPath].");
        }

        $manifest = json_decode(file_get_contents($path), true);

        if (! is_array($manifest)) {
            throw new PluginException('The plugin.json file is not valid JSON.');
        }

        foreach (['id', 'version', 'plugin'] as $required) {
            if (empty($manifest[$required])) {
                throw new PluginException("Missing [$required] in plugin.json.");
            }
        }

        return $manifest;
    }

    /**
     * The plugin.json of an installed plugin, empty when it cannot be read.
     *
     * @return array<string, mixed>
     */
    public function manifestOf(string $id): array
    {
        try {
            return $this->readManifest(storage_path('plugins/'.$this->sanitizeId($id)));
        } catch (PluginException) {
            // Loaded from elsewhere, as in the tests of a plugin
            return $this->manifests[$this->sanitizeId($id)] ?? [];
        }
    }

    /**
     * The name of the folder of a plugin, and its identifier for the panel.
     */
    public function sanitizeId(string $id): string
    {
        return str_replace('/', '-', preg_replace('/[^a-z0-9\/\-]/', '', $id));
    }
}
