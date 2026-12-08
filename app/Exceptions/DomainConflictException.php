<?php

namespace App\Exceptions;

use RuntimeException;

class DomainConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'CONFLICT',
        public readonly array $context = [],
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }
}
