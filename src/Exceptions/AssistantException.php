<?php

namespace Creopse\Creopse\Exceptions;

use Creopse\Creopse\Enums\ResponseErrorCode;
use RuntimeException;
use Throwable;

class AssistantException extends RuntimeException
{
    public function __construct(public readonly ResponseErrorCode $reason, ?Throwable $previous = null)
    {
        parent::__construct($reason->value, previous: $previous);
    }
}
