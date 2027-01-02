<?php

namespace Creopse\Creopse\Http\Controllers\Settings;

use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Services\AppSettingRules;
use Creopse\Creopse\Services\Assistant\AssistantSettings;
use Creopse\Creopse\Services\Backups\Backups;
use Creopse\Creopse\Services\LoginCodes;
use Creopse\Creopse\Services\PluginSettings;
use Creopse\Creopse\Services\SiteLanguages;
use Creopse\Creopse\Services\Translator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AppSettingController extends Controller
{
    /**
     * Settings safe to expose without authentication - the login page and
     * other pre-auth screens need these to render branding. Deliberately
     * an allowlist, not a blocklist: `app_settings` also holds real
     * secrets (translation API keys), so any key not listed here stays
     * behind auth:sanctum by default, including new ones added later.
     */
    private const PUBLIC_KEYS = ['basePath', 'adminProfileTypeLabel', 'displayAdminProfileType', 'allowAdminRegistration', 'allowSiteRegistration'];

    /**
     * Permissions whose screens translate texts.
     */
    public const TRANSLATION_PERMISSIONS = [
        PermissionList::MANAGE_APP_SETTINGS->value,
        PermissionList::MANAGE_CONTENT->value,
        PermissionList::MANAGE_NEWS->value,
        PermissionList::CREATE_ARTICLE->value,
        PermissionList::EDIT_ARTICLE->value,
    ];

    public function index()
    {
        $user = Auth::user();

        // Only those who set the translation API keys get them. The others
        // are told that texts can be translated: the server does it.
        $settings = $user->can(PermissionList::MANAGE_APP_SETTINGS->value)
            ? AppSetting::query()
            : AppSetting::where(fn ($query) => $query->where('key', 'not like', 'translation.%')->orWhere('key', Translator::SERVICE_SETTING));

        // A plugin has its own screen, and may ask for another permission
        $settings = $settings->where('key', 'not like', PluginSettings::PREFIX.'%')
            // Read by AssistantController only, which keeps its key
            ->where('key', 'not like', AssistantSettings::PREFIX.'%')
            ->get();

        // Until it is chosen, the one of the configuration
        if ($settings->where('key', AppSetting::DEFAULT_LANGUAGE)->whereNotNull('value')->isEmpty()) {
            $settings = $settings->where('key', '!=', AppSetting::DEFAULT_LANGUAGE)->values()
                ->push(new AppSetting(['key' => AppSetting::DEFAULT_LANGUAGE, 'value' => app(SiteLanguages::class)->default()]));
        }

        if ($user->canAny(self::TRANSLATION_PERMISSIONS)) {
            $settings->push(new AppSetting([
                'key' => 'translation.available',
                'value' => Translator::isConfigured() ? '1' : '0',
            ]));
        }

        if ($user->can(PermissionList::USE_ASSISTANT->value)) {
            $settings->push(new AppSetting([
                'key' => AssistantSettings::PREFIX.'available',
                'value' => AssistantSettings::key() !== null ? '1' : '0',
            ]));
        }

        return $this->sendResponse($settings);
    }

    public function publicIndex()
    {
        $settings = AppSetting::where(function ($query) {
            $query->whereIn('key', self::PUBLIC_KEYS)
                ->orWhere('key', 'like', 'appearance.%');
        })->get();

        return $this->sendResponse($settings);
    }

    public function update(Request $request)
    {
        $settings = collect($request->all())
            ->mapWithKeys(fn ($value, $key) => [Str::camel((string) $key) => $value])
            ->except([
                // Changed by TwoFactorController only, which asks for a proof
                LoginCodes::SETTING,
                // Need the permission of the backups
                ...Backups::SETTINGS,
                // Told by the server
                'translation.available',
            ])
            ->reject(fn ($value, $key) => Str::startsWith($key, [PluginSettings::PREFIX, AssistantSettings::PREFIX]))
            ->all();

        if ($errors = AppSettingRules::errors($settings)) {
            return $this->sendResponse(
                $errors,
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Settings validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        foreach ($settings as $key => $value) {
            AppSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (string) (int) $value : $value]);
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'App settings updated successfully'
        );
    }
}
