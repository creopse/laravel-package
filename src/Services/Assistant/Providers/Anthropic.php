<?php

namespace Creopse\Creopse\Services\Assistant\Providers;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\AssistantException;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Log;

/**
 * Claude.
 */
class Anthropic implements Provider
{
    /** @var callable|null */
    private $handler;

    /**
     * @param  callable|null  $handler  Answers in place of the network, in the tests
     */
    public function __construct($handler = null)
    {
        $this->handler = $handler;
    }

    public function check(string $key, string $model): void
    {
        $this->call(fn () => $this->client($key)->models->retrieve($model));
    }

    public function ask(string $key, string $model, string $instructions, array $content, array $schema, int $maxTokens): Answer
    {
        $message = $this->call(fn () => $this->client($key)->messages->create(
            maxTokens: $maxTokens,
            messages: [['role' => 'user', 'content' => $content]],
            model: $model,
            outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            system: $instructions,
        ));

        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return new Answer(
            $text,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
            isRefused: $message->stopReason === 'refusal',
            cutBy: $message->stopReason === 'end_turn' ? null : (string) $message->stopReason,
        );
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
        } catch (NotFoundException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_MODEL_REFUSED, $e);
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
}
