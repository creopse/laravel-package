<?php

namespace Creopse\Creopse\Services\Assistant;

use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Models\AssistantRequest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The keys, the model and the monthly limit of the assistant. Each provider has
 * its key, and the model tells which one is used. A key spends the money of its
 * owner: it is encrypted, and never leaves the server.
 */
class AssistantSettings
{
    /** The settings that only AssistantController reads and changes */
    public const PREFIX = 'assistant.';

    public const ANTHROPIC = 'anthropic';

    public const OPENAI = 'openai';

    /**
     * The models of each provider, the one to start with first, and the price of
     * a million tokens in dollars: those sent, then those written
     */
    public const MODELS = [
        self::ANTHROPIC => [
            'claude-opus-5-6' => [4.0, 20.0],
            'claude-sonnet-5-6' => [2.0, 10.0],
            'claude-haiku-5-5' => [0.1, 0.5],
        ],
        self::OPENAI => [
            'gpt-6.2-sol' => [2.0, 10.0],
            'gpt-6.3-astra' => [8.0, 40.0],
            'gpt-6-luna' => [0.1, 0.5],
        ],
    ];

    public const MAX_LIMIT = 1000;

    /** What an image usually takes, until the site has its own requests: tokens sent, then written */
    private const USUAL_ALT = [1600, 350];

    /** The requests an estimate is made from */
    private const SAMPLE = 50;

    private const KEYS = [
        self::ANTHROPIC => self::PREFIX.'apiKey',
        self::OPENAI => self::PREFIX.'openaiKey',
    ];

    private const MODEL = self::PREFIX.'model';

    private const LIMIT = self::PREFIX.'monthlyLimit';

    private const DEFAULT_MODEL = 'claude-opus-5-6';

    private const DEFAULT_LIMIT = 10;

    /**
     * That of the provider in use, unless another one is asked for.
     */
    public static function key(?string $provider = null): ?string
    {
        $value = self::value(self::KEYS[$provider ?? self::providerOf(self::model())]);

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

        return in_array($model, self::models(), true) ? (string) $model : self::DEFAULT_MODEL;
    }

    /**
     * @return list<string>
     */
    public static function models(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::MODELS)));
    }

    public static function providerOf(string $model): string
    {
        return isset(self::MODELS[self::OPENAI][$model]) ? self::OPENAI : self::ANTHROPIC;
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
     * @return array{has_key: bool, model: string, providers: list<array{id: string, has_key: bool, models: list<string>}>, monthly_limit: int, spent: float}
     */
    public static function current(): array
    {
        return [
            'has_key' => self::key() !== null,
            'model' => self::model(),
            'providers' => array_map(fn (string $provider) => [
                'id' => $provider,
                'has_key' => self::key($provider) !== null,
                'models' => array_keys(self::MODELS[$provider]),
            ], array_keys(self::MODELS)),
            'monthly_limit' => self::limit(),
            'spent' => self::spent(),
        ];
    }

    /**
     * About what the alternative text of an image costs, from the last ones with
     * this model, and what is left for the month. In dollars.
     *
     * @return array{per_image: float, remaining: float}
     */
    public static function altEstimate(): array
    {
        $model = self::model();
        $average = AssistantRequest::where(['task' => 'alt', 'model' => $model])->latest('id')->limit(self::SAMPLE)->pluck('cost')->avg();
        [$input, $output] = self::USUAL_ALT;

        return [
            'per_image' => round((float) ($average ?? self::cost($model, $input, $output)), 6),
            'remaining' => max(0, round(self::limit() - self::spent(), 4)),
        ];
    }

    public static function cost(string $model, int $inputTokens, int $outputTokens): float
    {
        [$inputPrice, $outputPrice] = self::MODELS[self::providerOf($model)][$model];

        return ($inputTokens * $inputPrice + $outputTokens * $outputPrice) / 1_000_000;
    }

    public static function saveKey(?string $key, string $provider = self::ANTHROPIC): void
    {
        self::save(self::KEYS[$provider], filled($key) ? Crypt::encryptString($key) : null);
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
