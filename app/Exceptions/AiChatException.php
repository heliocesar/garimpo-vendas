<?php

namespace App\Exceptions;

use RuntimeException;

class AiChatException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly bool $timedOut = false,
        public readonly string $provider = '',
        public readonly string $errorCode = '',
    ) {
        parent::__construct($message);
    }
}
