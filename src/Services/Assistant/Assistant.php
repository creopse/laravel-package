<?php

namespace Creopse\Creopse\Services\Assistant;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\Usage;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\AssistantException;
use Creopse\Creopse\Models\AssistantRequest;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Asks Claude for a text, with the key of the site and within its monthly
 * limit. It only proposes: what it writes is saved by a person.
 */
class Assistant
{
    private const TIMEOUT = 60;

    // Its reasoning is counted in it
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
        $this->call(fn () => $this->client($key)->models->retrieve($model));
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
    public function ask(string $task, string $instructions, array $content, array $schema): array
    {
        $key = AssistantSettings::key() ?? throw new AssistantException(ResponseErrorCode::ASSISTANT_NOT_CONFIGURED);

        // The request that reaches the limit still ends: its price is not known before
        if (AssistantSettings::spent() >= AssistantSettings::limit()) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_LIMIT_REACHED);
        }

        $model = AssistantSettings::model();

        $message = $this->call(fn () => $this->client($key)->messages->create(
            maxTokens: self::MAX_TOKENS,
            messages: [['role' => 'user', 'content' => $content]],
            model: $model,
            outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            system: $instructions,
        ));

        // Paid, whatever it answered
        $this->count($task, $model, $message->usage);

        if ($message->stopReason === 'refusal') {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_REFUSED);
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        $answer = json_decode($text, true);

        if ($message->stopReason !== 'end_turn' || ! is_array($answer)) {
            Log::warning("The assistant gave no usable answer ({$task}): {$message->stopReason}");

            throw new AssistantException(ResponseErrorCode::ASSISTANT_FAILED);
        }

        return $answer;
    }

    private function client(string $key): Client
    {
        return new Client(apiKey: $key, requestOptions: [
            'transporter' => new HttpClient(['timeout' => self::TIMEOUT, 'connect_timeout' => 5, ...($this->handler ? ['handler' => $this->handler] : [])]),
            'maxRetries' => $this->handler ? 0 : 1,
        ]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $send
     * @return T
     *
     * @throws AssistantException
     */
    private function call(callable $send): mixed
    {
        try {
            return $send();
        } catch (AuthenticationException|PermissionDeniedException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_KEY_REFUSED, $e);
        } catch (PaymentRequiredException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_NO_CREDIT, $e);
        } catch (RateLimitException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_BUSY, $e);
        } catch (APIStatusException $e) {
            // An account without credits is also told by a 400
            if (str_contains($e->getMessage(), 'credit balance')) {
                throw new AssistantException(ResponseErrorCode::ASSISTANT_NO_CREDIT, $e);
            }

            Log::error('The assistant could not answer: '.$e->getMessage());

            throw new AssistantException(
                $e->status >= 500 ? ResponseErrorCode::ASSISTANT_BUSY : ResponseErrorCode::ASSISTANT_FAILED,
                $e
            );
        } catch (APIConnectionException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_UNREACHABLE, $e);
        }
    }

    private function count(string $task, string $model, Usage $usage): void
    {
        [$inputPrice, $outputPrice] = AssistantSettings::MODELS[$model];

        AssistantRequest::create([
            'user_id' => Auth::id(),
            'task' => $task,
            'model' => $model,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cost' => ($usage->inputTokens * $inputPrice + $usage->outputTokens * $outputPrice) / 1_000_000,
        ]);
    }
}
