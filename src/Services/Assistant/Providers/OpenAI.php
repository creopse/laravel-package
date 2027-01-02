<?php

namespace Creopse\Creopse\Services\Assistant\Providers;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Exceptions\AssistantException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

/**
 * The GPT models, by the Responses API. OpenAI has no library of its own for PHP.
 */
class OpenAI implements Provider
{
    private const URL = 'https://api.openai.com/v1';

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
        $this->send($key, 'GET', "models/{$model}");
    }

    public function ask(string $key, string $model, string $instructions, array $content, array $schema, int $maxTokens): Answer
    {
        $response = $this->send($key, 'POST', 'responses', [
            'model' => $model,
            'instructions' => $instructions,
            'input' => [['role' => 'user', 'content' => array_map($this->block(...), $content)]],
            'reasoning' => ['effort' => 'low'],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'answer', 'schema' => $schema, 'strict' => true]],
            'max_output_tokens' => $maxTokens,
            // Without it, OpenAI keeps the answer to be read again
            'store' => false,
        ]);

        $text = '';
        $isRefused = false;

        foreach ($response['output'] ?? [] as $item) {
            foreach ($item['type'] === 'message' ? $item['content'] : [] as $part) {
                $text .= $part['type'] === 'output_text' ? $part['text'] : '';
                $isRefused = $isRefused || $part['type'] === 'refusal';
            }
        }

        $status = (string) ($response['status'] ?? 'unknown');
        $cutBy = $status === 'completed' ? null : (string) ($response['incomplete_details']['reason'] ?? $status);

        return new Answer(
            $text,
            (int) ($response['usage']['input_tokens'] ?? 0),
            // Its reasoning is counted in it
            (int) ($response['usage']['output_tokens'] ?? 0),
            isRefused: $isRefused || $cutBy === 'content_filter',
            cutBy: $cutBy,
        );
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, string>
     */
    private function block(array $block): array
    {
        return $block['type'] === 'image'
            ? ['type' => 'input_image', 'image_url' => "data:{$block['source']['mediaType']};base64,{$block['source']['data']}"]
            : ['type' => 'input_text', 'text' => $block['text']];
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     *
     * @throws AssistantException
     */
    private function send(string $key, string $method, string $path, ?array $body = null): array
    {
        $client = new Client([
            'timeout' => self::TIMEOUT,
            'connect_timeout' => 5,
            'http_errors' => false,
            ...($this->handler ? ['handler' => $this->handler] : []),
        ]);

        try {
            $response = $client->request($method, rtrim(getenv('OPENAI_BASE_URL') ?: self::URL, '/')."/{$path}", [
                'headers' => ['Authorization' => "Bearer {$key}", 'Accept' => 'application/json'],
                ...($body ? ['json' => $body] : []),
            ]);
        } catch (GuzzleException $e) {
            throw new AssistantException(ResponseErrorCode::ASSISTANT_UNREACHABLE, $e);
        }

        $status = $response->getStatusCode();
        $answer = json_decode((string) $response->getBody(), true);

        if ($status === 200 && is_array($answer)) {
            return $answer;
        }

        $error = is_array($answer['error'] ?? null) ? $answer['error'] : [];
        $reason = $this->reason($status, (string) ($error['code'] ?? ''), (string) ($error['type'] ?? ''));

        if (in_array($reason, [ResponseErrorCode::ASSISTANT_FAILED, ResponseErrorCode::ASSISTANT_REFUSED], true)) {
            Log::error("The assistant could not answer: {$status} ".($error['message'] ?? ''));
        }

        throw new AssistantException($reason);
    }

    private function reason(int $status, string $code, string $type): ResponseErrorCode
    {
        // No credit left, or a limit that the owner of the account has set
        $isOutOfMoney = $type === 'insufficient_quota'
            || in_array($code, ['insufficient_quota', 'credit_balance_exhausted'], true)
            || preg_match('/_(spend|usage)_limit_exceeded$/', $code);

        return match (true) {
            (bool) $isOutOfMoney => ResponseErrorCode::ASSISTANT_NO_CREDIT,
            // Against its rules of use
            in_array($code, ['invalid_prompt', 'misalignment_policy_violation'], true) => ResponseErrorCode::ASSISTANT_REFUSED,
            $code === 'model_not_found', $status === 404 => ResponseErrorCode::ASSISTANT_MODEL_REFUSED,
            $status === 401, $status === 403 => ResponseErrorCode::ASSISTANT_KEY_REFUSED,
            $status === 429, $status >= 500 => ResponseErrorCode::ASSISTANT_BUSY,
            default => ResponseErrorCode::ASSISTANT_FAILED,
        };
    }
}
