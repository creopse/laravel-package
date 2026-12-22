<?php

namespace Creopse\Creopse\Helpers;

class UserAgent
{
    // The order matters: Edge and Opera also say Chrome, which says Safari
    private const BROWSERS = ['Edg' => 'Edge', 'OPR/' => 'Opera', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari'];

    private const SYSTEMS = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'macOS', 'Linux' => 'Linux'];

    /**
     * A short name for the device, such as "Firefox, macOS", or null when
     * nothing is recognized.
     */
    public static function describe(?string $userAgent): ?string
    {
        $parts = array_filter([self::first(self::BROWSERS, $userAgent), self::first(self::SYSTEMS, $userAgent)]);

        return $parts ? implode(', ', $parts) : null;
    }

    /**
     * @param  array<string, string>  $names
     */
    private static function first(array $names, ?string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains((string) $userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
