<?php

namespace App\Enums;

use App\Exceptions\InvalidTransitionException;

/**
 * Explicit state machine for status enums (spec §15, §32).
 * Each enum defines transitions(): array<string, list<self>>.
 */
trait Transitions
{
    /** @return list<self> */
    public function allowedNext(): array
    {
        return static::transitions()[$this->value] ?? [];
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }

    public function assertTransitionTo(self $to): void
    {
        if (! $this->canTransitionTo($to)) {
            throw new InvalidTransitionException(static::class, $this->value, $to->value);
        }
    }

    public function label(): string
    {
        return __('status.'.$this->value);
    }
}
