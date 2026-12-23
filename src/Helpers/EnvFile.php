<?php

namespace Creopse\Creopse\Helpers;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Writes values in the .env file of the site. The file is read back before it
 * is replaced: a value that cannot be written must not take the site down.
 */
class EnvFile
{
    public static function path(): string
    {
        return app()->environmentFilePath();
    }

    /**
     * Create the file from the one the project ships, when there is none
     */
    public static function ensureExists(): void
    {
        if (File::exists(self::path())) {
            return;
        }

        foreach (['.env.template', '.env.example'] as $name) {
            $template = dirname(self::path()).DIRECTORY_SEPARATOR.$name;

            if (File::exists($template)) {
                File::copy($template, self::path());

                return;
            }
        }

        throw new RuntimeException('.env.template or .env.example not found');
    }

    /**
     * @param  array<string, bool|int|string|null>  $values
     */
    public static function set(array $values): void
    {
        self::ensureExists();

        $values = array_map(self::toText(...), $values);
        $content = File::get(self::path());

        foreach ($values as $key => $value) {
            $line = $key.'='.self::escape($value);
            $pattern = '/^'.preg_quote($key, '/').'=[^\r\n]*/m';

            // A callback: a "$1" in a password is not a reference to a group
            $content = preg_match($pattern, $content)
                ? preg_replace_callback($pattern, fn () => $line, $content)
                : rtrim($content, "\r\n")."\n".$line."\n";
        }

        $written = Dotenv::parse($content);

        foreach ($values as $key => $value) {
            if (($written[$key] ?? null) !== $value) {
                throw new RuntimeException("{$key} cannot be written in the .env file");
            }
        }

        if (File::put(self::path(), $content) === false) {
            throw new RuntimeException('The .env file is not writable');
        }

        self::refreshConfig();
    }

    /**
     * Take the new values into account from the next request. A site that
     * caches its configuration keeps a cache.
     */
    private static function refreshConfig(): void
    {
        $wasCached = app()->configurationIsCached();

        Artisan::call('config:clear');

        if ($wasCached) {
            Artisan::call('config:cache');
        }
    }

    private static function toText(bool|int|string|null $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }

    private static function escape(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_.:\/@,+-]*$/', $value)) {
            return $value;
        }

        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$', "\n" => '\\n', "\r" => '\\r']).'"';
    }
}
