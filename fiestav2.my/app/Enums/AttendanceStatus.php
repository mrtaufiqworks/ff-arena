<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case NOT_CHECKED_IN = 'NOT_CHECKED_IN';
    case CHECKED_IN = 'CHECKED_IN';
    case REVERSED = 'REVERSED';

    public function label(): string
    {
        return __('status.'.$this->value);
    }
}
