<?php

namespace Creopse\Creopse\Helpers;

use Creopse\Creopse\Models\AppSetting;

/**
 * Address of a screen of the admin panel, for the links sent by e-mail
 */
class AdminUrl
{
    public static function to(string $path = ''): string
    {
        $site = (string) config('app.url');
        $admin = rtrim((string) (config('creopse.admin_url') ?: $site), '/');

        // On the domain of the site, the panel is served under its base path
        if (self::origin($admin) === self::origin($site) && ! trim((string) parse_url($admin, PHP_URL_PATH), '/')) {
            $basePath = AppSetting::where('key', 'basePath')->value('value');
            $admin .= '/'.trim($basePath ?: 'creopse', '/');
        }

        return $admin.'/'.ltrim($path, '/');
    }

    private static function origin(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST)).':'.parse_url($url, PHP_URL_PORT);
    }
}
