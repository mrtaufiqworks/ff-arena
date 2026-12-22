<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A user-facing business rule violation. Message is already localised and safe
 * to display. Rendered as a validation-style error (HTTP 422) or a flash error.
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'general')
    {
        parent::__construct($message);
    }
}
