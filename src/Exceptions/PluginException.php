<?php

namespace Creopse\Creopse\Exceptions;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Exception;
use Throwable;

class PluginException extends Exception
{
    /**
     * @param  array<string, mixed>|null  $data  what the panel needs to say it in its language
     */
    public function __construct(
        string $message,
        public readonly ResponseErrorCode $errorCode = ResponseErrorCode::PLUGIN_INVALID,
        public readonly ?array $data = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
