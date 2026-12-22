<?php

namespace App\Exceptions;

use RuntimeException;

/** Failure talking to Google Sheets / Drive or the local vault. Message must be redacted. */
class IntegrationException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
