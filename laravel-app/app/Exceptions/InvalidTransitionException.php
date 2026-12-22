<?php

namespace App\Exceptions;

class InvalidTransitionException extends BusinessRuleException
{
    public function __construct(string $enum, string $from, string $to)
    {
        parent::__construct(__('errors.invalid_transition', ['from' => __('status.'.$from), 'to' => __('status.'.$to)]));
    }
}
