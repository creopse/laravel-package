<?php

namespace Creopse\Creopse\Services\Assistant\Providers;

/**
 * It is paid, even when it is refused or not complete.
 */
class Answer
{
    public function __construct(
        public readonly string $text,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly bool $isRefused,
        /** Why it stopped before the end */
        public readonly ?string $cutBy = null,
    ) {}
}
