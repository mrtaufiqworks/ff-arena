<?php

namespace App\Enums;

enum PlayerCategory: string
{
    case ALUMNI = 'ALUMNI';
    case IMPORT = 'IMPORT';

    public function label(): string
    {
        return __('status.'.$this->value);
    }
}
