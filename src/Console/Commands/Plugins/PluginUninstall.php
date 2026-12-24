<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginUninstall extends PluginCommand
{
    protected $signature = 'plugin:uninstall
                            {plugin : Its identifier, such as acme/shop}
                            {--keep-data : Leave its tables, its settings and its permissions}
                            {--force : Do not ask for a confirmation}';

    protected $description = 'Remove a plugin, with its data unless told otherwise';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $id = $this->installed($manager, $installer);
        $keep = $this->option('keep-data');

        if (! $keep && ! $this->confirmDestruction("the plugin $id and all its data")) {
            return self::FAILURE;
        }

        $installer->uninstall($id, $keep);
        $this->info("$id is removed.".($keep ? ' Its data is still there.' : ''));

        return self::SUCCESS;
    }
}
