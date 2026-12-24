<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginInstall extends PluginCommand
{
    protected $signature = 'plugin:install
                            {file : The archive of the plugin}
                            {--disabled : Do not enable it}';

    protected $description = 'Install a plugin from its archive, and enable it';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $this->withArchive($manager, $installer, function (string $path, array $manifest, string $id) use ($installer) {
            if (is_dir($installer->backendPath($id))) {
                throw new PluginException("The plugin [$id] is already installed. Use plugin:update.");
            }

            $installer->install($id, $path);
            $this->info("$id {$manifest['version']} is installed.");

            if (! $this->option('disabled')) {
                $installer->enable($id);
                $this->info('It is enabled.');
            }
        });

        return self::SUCCESS;
    }
}
