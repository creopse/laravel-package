<?php

namespace Creopse\Creopse\Support;

use Composer\Semver\VersionParser;

/**
 * Says what is wrong in a plugin.json, in words that tell where to look. Read when a
 * plugin is packaged, linked and installed.
 *
 * Needs nothing of Laravel: the script that packages a plugin runs without it.
 */
class PluginManifest
{
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'color', 'email', 'url', 'secret'];

    private const ID = '/^[a-z0-9][a-z0-9-]*\/[a-z0-9][a-z0-9-]*$/D';

    private const NAME = '/^[A-Za-z][A-Za-z0-9_]*$/D';

    /** @var list<string> */
    private array $errors = [];

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function __construct(private readonly array $manifest) {}

    /**
     * @param  mixed  $manifest  the content of the file, decoded
     * @return list<string>
     */
    public static function errors(mixed $manifest): array
    {
        if (! is_array($manifest) || ($manifest && array_is_list($manifest))) {
            return ['It must hold a JSON object.'];
        }

        $check = new self($manifest);
        $check->identity();
        $check->server();
        $check->pages();
        $check->settings();
        $check->permission('dashboard', $manifest['dashboard'] ?? null);

        return $check->errors;
    }

    private function identity(): void
    {
        $id = $this->manifest['id'] ?? null;

        if (! is_string($id) || ! preg_match(self::ID, $id)) {
            $this->errors[] = '"id" must look like "vendor/plugin-name", with small letters, digits and hyphens.';
        }

        $this->version('version', $this->manifest['version'] ?? null);

        foreach (['name', 'description'] as $key) {
            $this->text($key, $this->manifest[$key] ?? '');
        }
    }

    private function server(): void
    {
        $class = $this->manifest['plugin'] ?? null;
        $folders = $this->manifest['autoload']['psr-4'] ?? [];

        if (! is_string($class) || $class === '') {
            $this->errors[] = '"plugin" must be the name of the class of the plugin.';
        }

        if (! is_array($folders)) {
            $this->errors[] = '"autoload.psr-4" must give a folder for each namespace.';
        }

        foreach (is_array($folders) ? $folders : [] as $namespace => $folder) {
            if (! is_string($folder) || ! str_ends_with((string) $namespace, '\\')) {
                $this->errors[] = "\"autoload.psr-4\": the namespace \"{$namespace}\" must end with a backslash and have a folder.";
            }
        }

        $dependencies = $this->manifest['dependencies'] ?? [];

        if (! is_array($dependencies)) {
            $this->errors[] = '"dependencies" must give a version for each plugin.';
        }

        foreach (is_array($dependencies) ? $dependencies : [] as $id => $constraint) {
            $this->constraint("dependencies.{$id}", $constraint ?: '*');
        }

        if (isset($this->manifest['extra']['min-core-version'])) {
            $this->version('extra.min-core-version', $this->manifest['extra']['min-core-version']);
        }
    }

    private function pages(): void
    {
        $pages = $this->manifest['pages'] ?? [];
        $names = [];

        if (! is_array($pages) || ! array_is_list($pages)) {
            $this->errors[] = '"pages" must be a list.';

            return;
        }

        foreach ($pages as $index => $page) {
            $where = "pages[{$index}]";
            $name = is_array($page) ? $page['name'] ?? null : null;

            if (! is_string($name) || ! preg_match(self::NAME, $name)) {
                $this->errors[] = "\"{$where}.name\" must be a word, with letters and digits.";

                continue;
            }

            if (in_array($name, $names, true)) {
                $this->errors[] = "\"{$where}.name\": two pages are named \"{$name}\".";
            }

            $names[] = $name;

            if (! is_string($page['path'] ?? null) || trim($page['path'], '/') === '') {
                $this->errors[] = "\"{$where}.path\" must be an address, such as \"/home\".";
            }

            if (empty($page['title'])) {
                $this->errors[] = "\"{$where}.title\" is missing.";
            }

            $this->text("{$where}.title", $page['title'] ?? '');
            $this->permission($where, $page);
        }

        $index = $this->manifest['indexPageName'] ?? null;

        if ($index !== null && $names && ! in_array($index, $names, true)) {
            $this->errors[] = '"indexPageName" must be the name of a page: '.implode(', ', $names).'.';
        }
    }

    private function settings(): void
    {
        $settings = $this->manifest['settings'] ?? null;
        $this->permission('settings', $settings);

        $fields = is_array($settings) ? $settings['fields'] ?? [] : [];
        $keys = [];

        if (! is_array($fields) || ! array_is_list($fields)) {
            $this->errors[] = '"settings.fields" must be a list.';

            return;
        }

        foreach ($fields as $index => $field) {
            $where = "settings.fields[{$index}]";
            $key = is_array($field) ? $field['key'] ?? null : null;

            if (! is_string($key) || ! preg_match(self::NAME, $key)) {
                $this->errors[] = "\"{$where}.key\" must be a word, with letters, digits and _.";

                continue;
            }

            if (in_array($key, $keys, true)) {
                $this->errors[] = "\"{$where}.key\": two settings are named \"{$key}\".";
            }

            $keys[] = $key;
            $type = $field['type'] ?? 'text';

            if (! in_array($type, self::FIELD_TYPES, true)) {
                $this->errors[] = "\"{$where}.type\" must be one of: ".implode(', ', self::FIELD_TYPES).'.';
            }

            foreach (['label', 'help', 'placeholder'] as $text) {
                $this->text("{$where}.{$text}", $field[$text] ?? '');
            }

            if ($type === 'select') {
                $this->options("{$where}.options", $field['options'] ?? null);
            }

            // It would be in an archive that anyone can open
            if ($type === 'secret' && ($field['default'] ?? '') !== '') {
                $this->errors[] = "\"{$where}\": a secret cannot have a default value.";
            }

            if (! is_scalar($field['default'] ?? '')) {
                $this->errors[] = "\"{$where}.default\" must be a text, a number, true or false.";
            }

            $rules = $field['rules'] ?? [];

            if (! is_string($rules) && ! (is_array($rules) && array_filter($rules, 'is_string') === $rules)) {
                $this->errors[] = "\"{$where}.rules\" must be validation rules of Laravel, such as \"max:50\".";
            }
        }
    }

    private function options(string $where, mixed $options): void
    {
        $valid = is_array($options) && $options && array_is_list($options);

        foreach ($valid ? $options : [] as $option) {
            $valid = $valid && is_array($option) && is_scalar($option['value'] ?? null);
        }

        if (! $valid) {
            $this->errors[] = "\"{$where}\" must be a list of { \"value\", \"label\" }.";
        }
    }

    /**
     * A text, or one for each language.
     */
    private function text(string $where, mixed $text): void
    {
        if (is_string($text) || (is_array($text) && $text && ! array_is_list($text) && array_filter($text, 'is_string') === $text)) {
            return;
        }

        $this->errors[] = "\"{$where}\" must be a text, or one for each language: { \"en\": \"...\", \"fr\": \"...\" }.";
    }

    private function permission(string $where, mixed $part): void
    {
        $permission = is_array($part) ? $part['permission'] ?? null : null;
        $names = is_array($permission) ? $permission : [$permission ?? 'none'];

        if (! $names || array_filter($names, fn ($name) => is_string($name) && $name !== '') !== $names) {
            $this->errors[] = "\"{$where}.permission\" must be the name of a permission, or a list of them.";
        }
    }

    private function version(string $where, mixed $version): void
    {
        try {
            (new VersionParser)->normalize(is_string($version) ? $version : '');
        } catch (\UnexpectedValueException) {
            $this->errors[] = "\"{$where}\" must be a version, such as \"1.0.0\".";
        }
    }

    private function constraint(string $where, mixed $constraint): void
    {
        try {
            (new VersionParser)->parseConstraints(is_string($constraint) ? $constraint : '');
        } catch (\UnexpectedValueException) {
            $this->errors[] = "\"{$where}\" must be a version constraint, such as \"^1.0\".";
        }
    }
}
