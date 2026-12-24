<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Contracts\PluginInterface;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\PluginManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/**
 * Puts the files and the tables of a plugin in place, and takes them away.
 * What fails leaves the site as it was.
 */
class PluginInstaller
{
    protected bool $unfinished = false;

    public function __construct(protected PluginManager $manager, protected Application $app) {}

    public function backendPath(string $id): string
    {
        return storage_path("plugins/$id");
    }

    public function frontendPath(string $id): string
    {
        return public_path("creopse/plugins/$id");
    }

    /**
     * Read an archive and check that this site can run the plugin.
     *
     * @return array{0: string, 1: array<string, mixed>} the folder with its content, and its manifest
     *
     * @throws PluginException
     */
    public function open(UploadedFile $file): array
    {
        $path = storage_path('tmp/plugin_'.uniqid());
        $archive = new \ZipArchive;

        if ($archive->open($file->getPathname()) !== true) {
            throw new PluginException('The archive is not a plugin');
        }

        // Whatever happens to the request. Laravel may be gone by then
        register_shutdown_function(fn () => is_dir($path) && (new Filesystem)->deleteDirectory($path));

        $archive->extractTo($path);
        $archive->close();

        try {
            $manifest = $this->manager->readManifest($path);

            if ($this->manager->sanitizeId($manifest['id']) === '' || ! is_dir("$path/backend")) {
                throw new PluginException('The archive is not a plugin');
            }

            $this->manager->checkCoreVersion($manifest);
            $this->checkSyntax("$path/backend");

            // With its files from now on, to put them in place in one go
            File::move("$path/plugin.json", "$path/backend/plugin.json");

            return [$path, $manifest];
        } catch (\Throwable $e) {
            File::deleteDirectory($path);

            throw $e;
        }
    }

    /**
     * @throws PluginException
     */
    public function install(string $id, string $source): void
    {
        $this->orUndo(function () use ($id, $source) {
            $this->replace($id, $source);
            $this->migrate($id);
            $this->tryOut($id);
        }, function () use ($id) {
            try {
                $this->undoMigrations($id);
            } finally {
                $this->remove($this->backendPath($id));
                $this->remove($this->frontendPath($id));
            }
        });

        $this->refresh();
    }

    /**
     * Put a new version in place of the installed one, which comes back if it fails.
     *
     * @throws PluginException
     */
    public function update(string $id, string $source): void
    {
        $folders = [
            $this->backendPath($id) => storage_path("plugins/.backup-$id"),
            $this->frontendPath($id) => public_path("creopse/plugins/.backup-$id"),
        ];
        $had = array_filter(array_keys($folders), file_exists(...));
        $batch = $this->nextBatch();

        // Those of an update the server stopped in the middle
        array_map($this->remove(...), $folders);

        $this->orUndo(function () use ($id, $source, $folders) {
            foreach ($folders as $folder => $backup) {
                if (file_exists($folder)) {
                    $this->move($folder, $backup);
                }
            }

            $this->replace($id, $source);
            $this->migrate($id);
            $this->tryOut($id);
        }, function () use ($id, $folders, $had, $batch) {
            try {
                // With the files of the new version, the only ones that know them
                if ($batch !== null) {
                    $this->app->make('migrator')->rollback([$this->migrationsPath($id)], ['batch' => $batch]);
                }
            } finally {
                foreach ($folders as $folder => $backup) {
                    if (file_exists($backup)) {
                        $this->remove($folder);
                        $this->move($backup, $folder);
                    } elseif (! in_array($folder, $had, true)) {
                        $this->remove($folder);
                    }
                }
                $this->forgetCompiled($id);
            }
        });

        array_map($this->remove(...), $folders);

        $this->manager->forgetError($id);
        $this->refresh();
    }

    /**
     * Undo what a step did when it fails, even when PHP stops there: an error it cannot
     * recover from, or too long a time, runs no `catch`.
     */
    protected function orUndo(callable $step, callable $undo): void
    {
        $this->unfinished = true;

        register_shutdown_function(function () use ($undo) {
            if ($this->unfinished) {
                $undo();
            }
        });

        try {
            $step();
        } catch (\Throwable $e) {
            $this->unfinished = false;
            $undo();

            throw $e;
        }

        $this->unfinished = false;
    }

    /**
     * @throws PluginException
     */
    public function uninstall(string $id): void
    {
        $this->undoMigrations($id);

        // Before the files go: another request must not look for them
        $this->manager->setActive($id, false);
        $this->manager->forgetError($id);
        $this->manager->removePermissions($id);

        $this->remove($this->backendPath($id));
        $this->remove($this->frontendPath($id));

        $this->refresh();
    }

    /**
     * Forget what PHP and Laravel keep of the former files and routes.
     */
    public function refresh(): void
    {
        // The cached routes are the ones of the plugins that ran when they were written
        if ($this->app->routesAreCached()) {
            Artisan::call('route:clear');
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * @param  bool  $stays  whether the plugin stays there when it breaks, with its error
     *
     * @throws PluginException
     */
    public function tryOut(string $id, bool $stays = false): PluginInterface
    {
        try {
            return $this->manager->tryOut($this->backendPath($id), $stays);
        } catch (PluginException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->broken($e->getMessage(), $e);
        }
    }

    /**
     * An error in a file would else only be seen once the plugin runs. Its dependencies
     * may hold files for other versions of PHP, that it never reads.
     */
    protected function checkSyntax(string $path): void
    {
        foreach (Finder::create()->files()->in($path)->name('*.php')->exclude('vendor') as $file) {
            try {
                token_get_all($file->getContents(), TOKEN_PARSE);
            } catch (\ParseError $e) {
                throw $this->broken("{$file->getRelativePathname()}, line {$e->getLine()}: {$e->getMessage()}", $e);
            }
        }
    }

    protected function broken(string $message, \Throwable $previous): PluginException
    {
        return new PluginException($message, ResponseErrorCode::PLUGIN_BROKEN, ['message' => $message], $previous);
    }

    protected function replace(string $id, string $source): void
    {
        $this->move("$source/backend", $this->backendPath($id));

        if (is_dir("$source/frontend")) {
            $this->move("$source/frontend", $this->frontendPath($id));
        }

        $this->forgetCompiled($id);
    }

    /**
     * PHP may keep the code of the files that were at the same place.
     */
    protected function forgetCompiled(string $id): void
    {
        clearstatcache(true);

        if (! function_exists('opcache_invalidate') || ! is_dir($this->backendPath($id))) {
            return;
        }

        foreach (Finder::create()->files()->in($this->backendPath($id))->name('*.php') as $file) {
            @opcache_invalidate($file->getPathname(), true);
        }
    }

    protected function move(string $from, string $to): void
    {
        File::ensureDirectoryExists(dirname($to));

        if (@rename($from, $to)) {
            return;
        }

        // The folder of the site and the one of the storage may be on two disks
        if (! File::copyDirectory($from, $to)) {
            throw new \RuntimeException("Could not write in [$to].");
        }

        $this->remove($from);
    }

    /**
     * The folder of a plugin being written is often a link to its sources, which stay.
     */
    protected function remove(string $path): void
    {
        is_link($path) ? unlink($path) : File::deleteDirectory($path);
    }

    protected function migrationsPath(string $id): string
    {
        return $this->backendPath($id).'/database/migrations';
    }

    protected function nextBatch(): ?int
    {
        $migrator = $this->app->make('migrator');

        return $migrator->repositoryExists() ? $migrator->getRepository()->getNextBatchNumber() : null;
    }

    protected function migrate(string $id): void
    {
        if (! is_dir($this->migrationsPath($id))) {
            return;
        }

        try {
            Artisan::call('migrate', ['--path' => $this->migrationsPath($id), '--realpath' => true, '--force' => true]);
        } catch (\Throwable $e) {
            throw new PluginException(
                'Migration failed: '.$e->getMessage(),
                ResponseErrorCode::PLUGIN_MIGRATION_FAILED,
                previous: $e,
            );
        }
    }

    /**
     * Undo every migration of the plugin that ran, and only these. `migrate:rollback`
     * looks at the last ones of the whole site: it left the tables of a plugin
     * as soon as something else had been installed after it.
     */
    protected function undoMigrations(string $id): void
    {
        $migrator = $this->app->make('migrator');

        if (is_dir($this->migrationsPath($id)) && $migrator->repositoryExists()) {
            $migrator->reset([$this->migrationsPath($id)]);
        }
    }
}
