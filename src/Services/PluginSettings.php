<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\PluginManager;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The settings that the plugins declare in their plugin.json. Creopse shows them in the
 * panel, checks them and stores them.
 */
class PluginSettings
{
    public const PREFIX = 'plugin:';

    /** @var array<string, array<string, string|null>> what is stored, by plugin */
    private array $stored = [];

    public function __construct(private readonly PluginManager $manager) {}

    /**
     * The value of a setting, of the type it is declared with, or its default one.
     */
    public function get(string $id, string $key, mixed $default = null): mixed
    {
        return $this->all($id)[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(string $id): array
    {
        $stored = $this->stored($id);
        $values = [];

        foreach ($this->fields($id) as $field) {
            $key = $field['key'];
            $values[$key] = $this->read($field, array_key_exists($key, $stored) ? $stored[$key] : null);
        }

        return $values;
    }

    /**
     * Store values given by the plugin itself, or by its page.
     *
     * @param  array<string, mixed>  $values  those left out stay as they are
     *
     * @throws ValidationException
     */
    public function save(string $id, array $values): void
    {
        $fields = collect($this->fields($id))->keyBy('key')->intersectByKeys($values);
        $labels = $fields->map(fn (array $field) => $this->label($field))->all();

        $values = Validator::make($values, $fields->map(fn (array $field) => $this->rules($field))->all(), [], $labels)->validate();

        foreach ($values as $key => $value) {
            AppSetting::updateOrCreate(['key' => $this->name($id, $key)], ['value' => match (true) {
                $value === null || $value === '' => null,
                $fields[$key]['type'] === 'secret' => Crypt::encryptString((string) $value),
                $fields[$key]['type'] === 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                default => (string) $value,
            }]);
        }

        unset($this->stored[$this->manager->sanitizeId($id)]);
    }

    /**
     * The fields to show in the panel, with their values. It is told whether a secret is
     * set, never the secret.
     *
     * @return list<array<string, mixed>>
     */
    public function forPanel(string $id): array
    {
        $values = $this->all($id);

        return array_map(function (array $field) use ($values) {
            $value = $values[$field['key']];
            unset($field['rules']);

            return $field['type'] === 'secret'
                ? [...$field, 'value' => null, 'hasValue' => $value !== null]
                : [...$field, 'value' => $value];
        }, $this->fields($id));
    }

    public function forget(string $id): void
    {
        AppSetting::whereIn('key', array_keys($this->rows($id)))->delete();
        unset($this->stored[$this->manager->sanitizeId($id)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fields(string $id): array
    {
        return array_map(
            fn (array $field) => ['type' => 'text', 'required' => false, ...$field],
            $this->manager->manifestOf($id)['settings']['fields'] ?? [],
        );
    }

    /**
     * The name that the panel shows, for the messages.
     *
     * @param  array<string, mixed>  $field
     */
    private function label(array $field): string
    {
        $label = $field['label'] ?? $field['key'];

        return is_array($label)
            ? (string) ($label[app()->getLocale()] ?? $label[config('app.fallback_locale')] ?? (reset($label) ?: $field['key']))
            : $label;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<int, mixed>
     */
    private function rules(array $field): array
    {
        $rules = is_string($field['rules'] ?? []) ? explode('|', $field['rules']) : $field['rules'] ?? [];

        return [
            $field['required'] ? 'required' : 'nullable',
            ...match ($field['type']) {
                'number' => ['numeric'],
                'boolean' => ['boolean'],
                'email' => ['string', 'email'],
                'url' => ['string', 'url:http,https'],
                'select' => [Rule::in(array_column($field['options'] ?? [], 'value'))],
                'textarea' => ['string', 'max:20000'],
                default => ['string', 'max:2000'],
            },
            ...$rules,
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function read(array $field, ?string $value): mixed
    {
        if ($field['type'] === 'secret') {
            try {
                return $value === null ? null : Crypt::decryptString($value);
            } catch (DecryptException) {
                // The key of the site changed: it has to be entered again
                return null;
            }
        }

        $value ??= $field['default'] ?? null;

        return match (true) {
            $field['type'] === 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            $value === null => null,
            $field['type'] === 'number' => $value + 0,
            $field['type'] === 'select' => collect($field['options'] ?? [])->pluck('value')
                ->first(fn ($option) => (string) $option === (string) $value, $value),
            default => (string) $value,
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(string $id): array
    {
        return $this->stored[$this->manager->sanitizeId($id)] ??= collect($this->rows($id))
            ->mapWithKeys(fn (?string $value, string $name) => [substr($name, strlen($this->name($id, ''))) => $value])
            ->all();
    }

    /**
     * @return array<string, string|null>
     */
    private function rows(string $id): array
    {
        $prefix = $this->name($id, '');

        return AppSetting::where('key', 'like', $prefix.'%')->pluck('value', 'key')
            // LIKE ignores the case with some databases
            ->filter(fn (?string $value, string $name) => str_starts_with($name, $prefix))
            ->all();
    }

    private function name(string $id, string $key): string
    {
        return self::PREFIX.$this->manager->sanitizeId($id).':'.$key;
    }
}
