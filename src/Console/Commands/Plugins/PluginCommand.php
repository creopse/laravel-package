<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\Console\Commands\CreopseCommand;
use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;
use Illuminate\Support\Facades\File;

/**
 * The plugins of the site from a terminal, also when the panel does not open.
 */
abstract class PluginCommand extends CreopseCommand
{
    public function handle(PluginManager $manager, PluginInstaller $installer): int
    {
        try {
            return $this->perform($manager, $installer);
        } catch (PluginException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    abstract protected function perform(PluginManager $manager, PluginInstaller $installer): int;

    /**
     * The identifier given to the command, once sure that the plugin is there.
     */
    protected function installed(PluginManager $manager, PluginInstaller $installer): string
    {
        $id = $manager->sanitizeId($this->argument('plugin'));

        if ($id === '' || ! is_dir($installer->backendPath($id))) {
            throw new PluginException("The plugin [{$this->argument('plugin')}] is not installed.");
        }

        return $id;
    }

    /**
     * Open an archive for the time of an action, which gets the folder with its content,
     * its manifest and the identifier of the plugin.
     *
     * @param  callable(string, array<string, mixed>, string): void  $action
     */
    protected function withArchive(PluginManager $manager, PluginInstaller $installer, callable $action): void
    {
        $file = $this->argument('file');

        if (! is_file($file)) {
            throw new PluginException("No file at [$file].");
        }

        [$path, $manifest] = $installer->open($file);

        try {
            $action($path, $manifest, $manager->sanitizeId($manifest['id']));
        } finally {
            File::deleteDirectory($path);
        }
    }
}
