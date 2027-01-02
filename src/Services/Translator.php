<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\AssistantException;
use Creopse\Creopse\Exceptions\TranslationException;
use Creopse\Creopse\Models\AppSetting;
use Creopse\Creopse\Services\Assistant\AssistantSettings;
use Creopse\Creopse\Services\Assistant\Translation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Translates with the service chosen in the panel: Google, DeepL or the AI
 * assistant. From the server: DeepL refuses the calls of a browser, and the keys
 * stay here.
 */
class Translator
{
    private const GOOGLE_KEY = 'translation.googleTranslate.apiKey';

    private const DEEPL_KEY = 'translation.deeplTranslate.apiKey';

    public const SERVICE_SETTING = 'translation.service';

    public const GOOGLE = 'google';

    public const DEEPL = 'deepl';

    public const ASSISTANT = 'assistant';

    public const SERVICES = [self::GOOGLE, self::DEEPL, self::ASSISTANT];

    /**
     * Until one is chosen, the first that has a key. The assistant has to be
     * chosen: its key was given for something else.
     */
    public static function service(): ?string
    {
        $chosen = AppSetting::where('key', self::SERVICE_SETTING)->value('value');

        return match (true) {
            in_array($chosen, self::SERVICES, true) => $chosen,
            filled(self::key(self::GOOGLE_KEY)) => self::GOOGLE,
            filled(self::key(self::DEEPL_KEY)) => self::DEEPL,
            default => null,
        };
    }

    public static function isConfigured(): bool
    {
        return match (self::service()) {
            self::GOOGLE => filled(self::key(self::GOOGLE_KEY)),
            self::DEEPL => filled(self::key(self::DEEPL_KEY)),
            self::ASSISTANT => AssistantSettings::key() !== null,
            default => false,
        };
    }

    /**
     * @throws TranslationException
     * @throws AssistantException
     */
    public static function translate(string $text, string $target): string
    {
        $isHtml = $text !== strip_tags($text);
        $service = self::service();

        if ($service === self::ASSISTANT) {
            if (mb_strlen($text) > Translation::MAX_LENGTH) {
                throw new TranslationException(ResponseErrorCode::TRANSLATION_TOO_LONG);
            }

            return app(Translation::class)->translate($text, $target, $isHtml);
        }

        if ($service === self::GOOGLE && filled($key = self::key(self::GOOGLE_KEY))) {
            return self::read(
                fn (PendingRequest $http) => $http
                    // A key can be limited to the pages of the site
                    ->withHeaders(['X-Goog-Api-Key' => $key, 'Referer' => rtrim((string) config('app.url'), '/').'/'])
                    ->post('https://translation.googleapis.com/language/translate/v2', [
                        'q' => $text,
                        'target' => $target,
                        'format' => $isHtml ? 'html' : 'text',
                    ]),
                'data.translations.0.translatedText'
            );
        }

        if ($service === self::DEEPL && filled($key = self::key(self::DEEPL_KEY))) {
            // The keys of the free plan end with ":fx", and have their own address
            $host = str_ends_with($key, ':fx') ? 'api-free.deepl.com' : 'api.deepl.com';

            return self::read(
                fn (PendingRequest $http) => $http
                    ->withHeaders(['Authorization' => "DeepL-Auth-Key {$key}"])
                    ->post("https://{$host}/v2/translate", [
                        'text' => [$text],
                        'target_lang' => strtoupper($target),
                        ...($isHtml ? ['tag_handling' => 'html'] : []),
                    ]),
                'translations.0.text'
            );
        }

        throw new TranslationException(ResponseErrorCode::TRANSLATION_NOT_CONFIGURED);
    }

    /**
     * @param  callable(PendingRequest): Response  $send
     */
    private static function read(callable $send, string $path): string
    {
        try {
            $response = $send(Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20));
        } catch (ConnectionException) {
            throw new TranslationException(ResponseErrorCode::TRANSLATION_UNREACHABLE);
        }

        $translation = $response->json($path);

        if ($response->successful() && is_string($translation)) {
            return $translation;
        }

        throw new TranslationException(match (true) {
            // 456 is that of DeepL, once the characters of the month are used
            in_array($response->status(), [429, 456], true) => ResponseErrorCode::TRANSLATION_QUOTA,
            in_array($response->status(), [401, 403], true),
            // The answer of Google to a key that does not exist
            str_contains($response->body(), 'API_KEY_INVALID') => ResponseErrorCode::TRANSLATION_KEY_REFUSED,
            default => ResponseErrorCode::TRANSLATION_FAILED,
        });
    }

    private static function key(string $setting): ?string
    {
        return trim((string) AppSetting::where('key', $setting)->value('value')) ?: null;
    }
}
