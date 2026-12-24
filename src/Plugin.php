<?php

namespace Creopse\Creopse;

use Creopse\Creopse\Contracts\PluginInterface;
use Creopse\Creopse\Exceptions\PluginException;

/**
 * What a plugin extends. Its name, its version and what it depends on come from its
 * plugin.json, and its files are found where Creopse expects them.
 */
abstract class Plugin implements PluginInterface
{
    private ?string $root = null;

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    public function getId(): string
    {
        return $this->manifest()['id'];
    }

    public function getVersion(): string
    {
        return $this->manifest()['version'];
    }

    public function getDependencies(): array
    {
        return $this->manifest()['dependencies'] ?? [];
    }

    /**
     * A plugin that does more keeps these files with `parent::boot($manager)`.
     */
    public function boot(PluginManager $manager): void
    {
        $this->registerFiles($manager);
    }

    /**
     * Each of these is optional. `acme-shop` is the name of the folder of `acme/shop`:
     *
     *   routes/api.php        its routes, under /api
     *   routes/web.php        its public pages
     *   database/migrations   its tables
     *   config/config.php     config('acme-shop.…')
     *   resources/views       view('acme-shop::…')
     *   lang                  __('acme-shop::…')
     */
    protected function registerFiles(PluginManager $manager): void
    {
        $name = $manager->sanitizeId($this->getId());

        if (is_file($file = $this->path('config/config.php'))) {
            $manager->registerConfig($name, $file);
        }

        if (is_dir($folder = $this->path('database/migrations'))) {
            $manager->registerMigrations($folder);
        }

        if (is_dir($folder = $this->path('lang'))) {
            $manager->registerTranslations($name, $folder);
        }

        if (is_dir($folder = $this->path('resources/views'))) {
            $manager->registerViews($name, $folder);
        }

        if (is_file($file = $this->path('routes/api.php'))) {
            $manager->registerRoutes($file);
        }

        if (is_file($file = $this->path('routes/web.php'))) {
            $manager->registerWebRoutes($file);
        }
    }

    /**
     * A file of the plugin, from the folder that holds its plugin.json.
     */
    public function path(string $file = ''): string
    {
        return $this->root().($file === '' ? '' : "/$file");
    }

    private function root(): string
    {
        if ($this->root !== null) {
            return $this->root;
        }

        $folder = dirname((string) (new \ReflectionClass($this))->getFileName());

        while (! is_file("$folder/plugin.json")) {
            if ($folder === dirname($folder)) {
                throw new PluginException('No plugin.json found above the class ['.static::class.'].');
            }

            $folder = dirname($folder);
        }

        return $this->root = $folder;
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return $this->manifest ??= json_decode((string) file_get_contents($this->path('plugin.json')), true) ?? [];
    }
}
