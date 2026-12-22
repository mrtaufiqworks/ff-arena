<?php

namespace App\Enums;

enum WindowType: string
{
    case TEAM = 'TEAM';
    case PLAYER = 'PLAYER';
    case AMENDMENT = 'AMENDMENT';
    case FINAL = 'FINAL';

    public function label(): string
    {
        return __('windows.'.$this->value);
    }
}
