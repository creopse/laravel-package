<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginEnable extends PluginCommand
{
    protected $signature = 'plugin:enable {plugin : Its identifier, such as acme/shop}';

    protected $description = 'Enable an installed plugin';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $id = $this->installed($manager, $installer);
        $installer->enable($id);
        $this->info("$id is enabled.");

        return self::SUCCESS;
    }
}
