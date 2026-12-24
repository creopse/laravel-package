<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\Exceptions\PluginException;
use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginUpdate extends PluginCommand
{
    protected $signature = 'plugin:update {file : The archive of the new version}';

    protected $description = 'Update a plugin from its archive';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $this->withArchive($manager, $installer, function (string $path, array $manifest, string $id) use ($manager, $installer) {
            if (! is_dir($installer->backendPath($id))) {
                throw new PluginException("The plugin [$id] is not installed. Use plugin:install.");
            }

            if ($manager->isActive($id)) {
                $manager->checkDependencies($manifest);
                $manager->checkDependents($id, $manifest['version']);
            }

            $installer->update($id, $path);
            $this->info("$id is now in version {$manifest['version']}.");
        });

        return self::SUCCESS;
    }
}
