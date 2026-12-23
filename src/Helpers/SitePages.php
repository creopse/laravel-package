<?php

namespace Creopse\Creopse\Helpers;

use Illuminate\Support\Facades\File;

class SitePages
{
    /**
     * Whether the site has its own version of a page. The links of the e-mails
     * lead to some that a site may not have, which showed a blank screen:
     * Creopse then shows a plain one.
     */
    public static function has(string $component): bool
    {
        $folders = array_filter(
            [resource_path('js/pages'), resource_path('js/Pages')],
            File::isDirectory(...)
        );

        // Only the build was deployed: nothing to look at, trust the site
        if ($folders === []) {
            return true;
        }

        foreach ($folders as $folder) {
            foreach (['vue', 'tsx', 'jsx', 'ts', 'js', 'svelte'] as $extension) {
                if (File::exists("{$folder}/{$component}.{$extension}")) {
                    return true;
                }
            }
        }

        return false;
    }
}
