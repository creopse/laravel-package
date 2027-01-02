<?php

namespace Creopse\Creopse\Services\Assistant\Providers;

use Creopse\Creopse\Exceptions\AssistantException;

/**
 * A company whose models write the texts. The errors are told in the same
 * words, whichever it is.
 */
interface Provider
{
    public const TIMEOUT = 60;

    /**
     * Whether a key can be used with a model. It costs nothing.
     *
     * @throws AssistantException
     */
    public function check(string $key, string $model): void;

    /**
     * @param  list<array<string, mixed>>  $content  Blocks of text and images, as the Claude API describes them
     * @param  array<string, mixed>  $schema  The shape of the answer
     *
     * @throws AssistantException
     */
    public function ask(string $key, string $model, string $instructions, array $content, array $schema, int $maxTokens): Answer;
}
