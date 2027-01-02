<?php

namespace Creopse\Creopse\Services\Assistant;

use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\AssistantRequest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The key, the model and the monthly limit of the assistant. The key spends the
 * money of its owner: it is encrypted, and never leaves the server.
 */
class AssistantSettings
{
    /** The settings that only AssistantController reads and changes */
    public const PREFIX = 'assistant.';

    /** The price of a million tokens in dollars, those sent then those written */
    public const MODELS = [
        'claude-opus-5-6' => [4.0, 20.0],
        'claude-sonnet-5-6' => [2.0, 10.0],
        'claude-haiku-5-5' => [0.1, 0.5],
    ];

    public const MAX_LIMIT = 1000;

    private const KEY = self::PREFIX.'apiKey';

    private const MODEL = self::PREFIX.'model';

    private const LIMIT = self::PREFIX.'monthlyLimit';

    private const DEFAULT_MODEL = 'claude-opus-5-6';

    private const DEFAULT_LIMIT = 10;

    public static function key(): ?string
    {
        $value = self::value(self::KEY);

        try {
            return filled($value) ? Crypt::decryptString($value) : null;
        } catch (DecryptException) {
            // Restored on a site that has another APP_KEY: to type again
            return null;
        }
    }

    public static function model(): string
    {
        $model = self::value(self::MODEL);

        return array_key_exists((string) $model, self::MODELS) ? (string) $model : self::DEFAULT_MODEL;
    }

    /**
     * In dollars.
     */
    public static function limit(): int
    {
        return (int) (self::value(self::LIMIT) ?? self::DEFAULT_LIMIT);
    }

    /**
     * Since the first day of the month, in dollars.
     */
    public static function spent(): float
    {
        return round((float) AssistantRequest::where('created_at', '>=', now()->startOfMonth())->sum('cost'), 4);
    }

    /**
     * @return array{has_key: bool, model: string, models: list<string>, monthly_limit: int, spent: float}
     */
    public static function current(): array
    {
        return [
            'has_key' => self::key() !== null,
            'model' => self::model(),
            'models' => array_keys(self::MODELS),
            'monthly_limit' => self::limit(),
            'spent' => self::spent(),
        ];
    }

    public static function saveKey(?string $key): void
    {
        self::save(self::KEY, filled($key) ? Crypt::encryptString($key) : null);
    }

    public static function saveChoices(string $model, int $limit): void
    {
        self::save(self::MODEL, $model);
        self::save(self::LIMIT, (string) $limit);
    }

    private static function value(string $setting): ?string
    {
        return AppSetting::where('key', $setting)->value('value');
    }

    private static function save(string $setting, ?string $value): void
    {
        AppSetting::updateOrCreate(['key' => $setting], ['value' => $value]);
    }
}
