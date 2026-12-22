<?php

namespace Creopse\Creopse\Console\Concerns;

use Illuminate\Support\Facades\File;

/**
 * What the installation and the update of a site have in common.
 */
trait PublishesSiteFiles
{
    /**
     * Publish the admin panel, keeping the settings a site already has there.
     *
     * public/creopse is ignored by git: an API URL put back to the example
     * domain would break the admin panel without showing in any diff.
     */
    protected function publishAdmin(bool $force): void
    {
        $settings = [];

        foreach (['config.jsonc', '.htaccess'] as $file) {
            $path = public_path("creopse/{$file}");

            if (File::exists($path)) {
                $settings[$path] = File::get($path);
            }
        }

        $this->call('vendor:publish', [
            '--tag' => 'creopse-admin',
            '--force' => $force,
        ]);

        foreach ($settings as $path => $content) {
            File::put($path, $content);
        }

        if ($force) {
            $this->deleteOldAdminAssets();
        }
    }

    /**
     * Every version names its assets differently: those of the previous ones
     * would pile up. The plugins are in another folder.
     */
    private function deleteOldAdminAssets(): void
    {
        $current = dirname(__DIR__, 3).'/creopse/assets';
        $published = public_path('creopse/assets');

        if (! File::isDirectory($current) || ! File::isDirectory($published)) {
            return;
        }

        foreach (File::allFiles($published) as $file) {
            if (! File::exists("{$current}/{$file->getRelativePathname()}")) {
                File::delete($file->getPathname());
            }
        }
    }

    /**
     * The robots.txt of a new Laravel project allows everything and says
     * nothing else. Without it, Creopse answers with the address of the
     * sitemap. A file with other rules stays.
     */
    protected function removeDefaultRobotsFile(): void
    {
        $path = public_path('robots.txt');

        if (File::exists($path) && preg_match('/^User-agent:\s*\*\s+Disallow:$/i', trim(File::get($path)))) {
            File::delete($path);
        }
    }
}
