<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginDisable extends PluginCommand
{
    protected $signature = 'plugin:disable
                            {plugin : Its identifier, such as acme/shop}
                            {--force : Even when other plugins need it}';

    protected $description = 'Disable a plugin, without removing it';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $id = $this->installed($manager, $installer);
        $installer->disable($id, $this->option('force'));
        $this->info("$id is disabled.");

        return self::SUCCESS;
    }
}
