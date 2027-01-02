<?php

namespace Creopse\Creopse\Services\Assistant;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\AssistantException;
use Creopse\Creopse\Models\AssistantRequest;
use Creopse\Creopse\Services\Assistant\Providers\Answer;
use Creopse\Creopse\Services\Assistant\Providers\Anthropic;
use Creopse\Creopse\Services\Assistant\Providers\OpenAI;
use Creopse\Creopse\Services\Assistant\Providers\Provider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Asks for a text to the model chosen in the settings, with the key of the site
 * and within its monthly limit. It only proposes: what it writes is saved by a
 * person.
 */
class Assistant
{
    // The reasoning of the model is counted in it
    private const MAX_TOKENS = 8000;

    /** @var callable|null */
    private $handler;

    /**
     * @param  callable|null  $handler  Answers in place of the network, in the tests
     */
    public function __construct($handler = null)
    {
        $this->handler = $handler;
    }

    /**
     * Whether a key can be used. It costs nothing.
     *
     * @throws AssistantException
     */
    public function check(string $key, string $model): void
    {
        $this->provider($model)->check($key, $model);
    }

    /**
     * @param  string  $task  What the request is counted for
     * @param  string  $instructions  Ours: what comes from the site goes in the content
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $schema  The shape of the answer
     * @return array<string, mixed>
     *
     * @throws AssistantException
     */
    public function ask(string $task, string $instructions, array $content, array $schema, int $maxTokens = self::MAX_TOKENS): array
    {
        $key = AssistantSettings::key() ?? throw new AssistantException(ResponseErrorCode::ASSISTANT_NOT_CONFIGURED);

        // The request that reaches the limit still ends: its price is not known before
        if (AssistantSettings::spent() >= AssistantSettings::limit()) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_LIMIT_REACHED);
        }

        $model = AssistantSettings::model();
        $answer = $this->provider($model)->ask($key, $model, $instructions, $content, $schema, $maxTokens);

        // Paid, whatever it answered
        $this->count($task, $model, $answer);

        if ($answer->isRefused) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_REFUSED);
        }

        $data = json_decode($answer->text, true);

        if ($answer->cutBy !== null || ! is_array($data)) {
            Log::warning("The assistant gave no usable answer ({$task}, {$model}): ".($answer->cutBy ?? 'not the shape asked for'));

            throw new AssistantException(ResponseErrorCode::ASSISTANT_FAILED);
        }

        return $data;
    }

    private function provider(string $model): Provider
    {
        return match (AssistantSettings::providerOf($model)) {
            AssistantSettings::OPENAI => new OpenAI($this->handler),
            default => new Anthropic($this->handler),
        };
    }

    private function count(string $task, string $model, Answer $answer): void
    {
        AssistantRequest::create([
            'user_id' => Auth::id(),
            'task' => $task,
            'model' => $model,
            'input_tokens' => $answer->inputTokens,
            'output_tokens' => $answer->outputTokens,
            'cost' => AssistantSettings::cost($model, $answer->inputTokens, $answer->outputTokens),
        ]);
    }
}
