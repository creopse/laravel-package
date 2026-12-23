<?php

namespace Creopse\Creopse\Exceptions;

use Creopse\Creopse\Enums\ResponseErrorCode;
use RuntimeException;

class TranslationException extends RuntimeException
{
    public function __construct(public readonly ResponseErrorCode $reason)
    {
        parent::__construct($reason->value);
    }
}
