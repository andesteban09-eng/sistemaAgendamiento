<?php

namespace App\Exceptions;

use RuntimeException;

class AgendamientoException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode =
            'BOOKING_CONFLICT'
    ) {
        parent::__construct($message);
    }
}
