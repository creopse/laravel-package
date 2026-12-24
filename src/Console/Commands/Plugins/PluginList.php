<?php

namespace Creopse\Creopse\Console\Commands\Plugins;

use Creopse\Creopse\PluginManager;
use Creopse\Creopse\Services\PluginInstaller;

class PluginList extends PluginCommand
{
    protected $signature = 'plugin:list';

    protected $description = 'List the installed plugins';

    protected function perform(PluginManager $manager, PluginInstaller $installer): int
    {
        $rows = [];

        foreach (glob(storage_path('plugins/*/plugin.json')) ?: [] as $file) {
            $id = basename(dirname($file));
            $active = $manager->isActive($id);
            $error = $manager->errorOf($id);

            $rows[] = [
                $id,
                $manager->manifestOf($id)['version'] ?? '?',
                match (true) {
                    ! $active => 'disabled',
                    $error !== null => 'does not start',
                    default => 'enabled',
                },
                is_link(dirname($file)) ? readlink(dirname($file)) : '',
                $error ?? '',
            ];
        }

        $rows
            ? $this->table(['Plugin', 'Version', 'State', 'Linked to', 'Error'], $rows)
            : $this->info('No plugin is installed.');

        return self::SUCCESS;
    }
}
