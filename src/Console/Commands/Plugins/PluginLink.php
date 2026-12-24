<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginLink extends PluginCommand
{
    protected $signature = 'plugin:link {folder : The folder of the plugin, with its plugin.json}';

    protected $description = 'Use a plugin that you are writing, from its own folder';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $folder = realpath($this->argument('folder')) ?: $this->argument('folder');
        $id = $installer->link($folder);
        $this->info("$id is linked to $folder.");

        $installer->enable($id);
        $this->info('It is enabled.');

        return self::SUCCESS;
    }
}
