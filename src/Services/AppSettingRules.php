<?php

namespace Creopse\Creopse\Services;

use Closure;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\MenuItem;
use Creopse\Creopse\Models\Permalink;
use Creopse\Creopse\Services\Assistant\Translation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * What each setting of the panel accepts. A setting that is not known here,
 * such as that of a plugin, only has to be a text that can be stored.
 */
class AppSettingRules
{
    /**
     * Addresses that are not all seen in the routes, or answered by the web server
     */
    private const RESERVED_PATHS = ['api', 'storage', 'assets', 'build', 'vendor', 'sanctum', 'login', 'logout', 'up'];

    /**
     * No character that could close the style the color is written in
     */
    private const COLOR = 'regex:/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([0-9a-z.,%\/\s]+\)|(linear|radial)-gradient\([0-9a-z#().,%\/\s-]+\))$/i';

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, array<int, string>> The errors, by setting
     */
    public static function errors(array $settings): array
    {
        $errors = [];

        foreach ($settings as $key => $value) {
            // One by one: the dots of the names would be read as levels
            $validator = Validator::make(['value' => $value], ['value' => self::for($key)], [], ['value' => $key]);

            if ($validator->fails()) {
                $errors[$key] = $validator->errors()->get('value');
            }
        }

        return $errors;
    }

    /**
     * @return array<int, mixed>
     */
    private static function for(string $key): array
    {
        return match (true) {
            $key === 'basePath' => ['nullable', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/', self::freePath()],
            in_array($key, [
                'allowAdminRegistration', 'allowSiteRegistration', 'displayAdminProfileType',
                AppSetting::APPROVE_COMMENTS, AppSetting::CONFIRM_NEWSLETTER, AppSetting::LANGUAGE_ADDRESSES,
            ], true) => [
                'nullable', Rule::in(['0', '1', 'true', 'false', true, false]),
            ],
            $key === AppSetting::DEFAULT_LANGUAGE => ['nullable', Rule::in(SiteLanguages::AVAILABLE)],
            $key === 'adminProfileTypeLabel' => ['nullable', 'string', 'max:5000'],
            $key === Translator::SERVICE_SETTING => ['nullable', Rule::in(Translator::SERVICES)],
            $key === Translation::INSTRUCTIONS_SETTING => ['nullable', 'string', 'max:2000'],
            str_starts_with($key, 'translation.') => ['nullable', 'string', 'max:255'],
            str_starts_with($key, 'appearance.colors.'),
            str_starts_with($key, 'appearance.authPages.backgroundColor.') => ['nullable', 'string', 'max:500', self::COLOR],
            $key === 'appearance.authPages.brand.type' => ['nullable', Rule::in(['icon', 'logo'])],
            $key === 'appearance.authPages.brand.size' => ['nullable', 'integer', 'between:10,200'],
            str_starts_with($key, 'appearance.') => ['nullable', 'string', 'max:2048'],
            $key === 'content.iconPicker.valueType' => ['nullable', Rule::in(['svg', 'name'])],
            default => ['nullable', self::storable()],
        };
    }

    private static function storable(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_scalar($value) || strlen((string) $value) > 65535) {
                $fail('The :attribute setting must be a text.');
            }
        };
    }

    /**
     * The panel would not open at the address of something else
     */
    private static function freePath(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $current = AppSetting::where('key', 'basePath')->value('value') ?: 'creopse';

            // The files of the panel are in the folder "creopse"
            if (! is_string($value) || in_array($value, [$current, 'creopse'], true)) {
                return;
            }

            if (self::isTaken($value)) {
                $fail('This address is already used.');
            }
        };
    }

    private static function isTaken(string $path): bool
    {
        $first = fn (?string $address) => strtolower(explode('/', trim((string) $address, '/'))[0]);
        $path = strtolower($path);

        return in_array($path, self::RESERVED_PATHS, true)
            || file_exists(public_path($path))
            || MenuItem::whereNotNull('path')->pluck('path')->contains(fn ($address) => $first($address) === $path)
            || Permalink::whereNotNull('path_prefix')->pluck('path_prefix')->contains(fn ($address) => $first($address) === $path)
            || collect(Route::getRoutes()->getRoutes())->contains(fn ($route) => $first($route->uri()) === $path);
    }
}
