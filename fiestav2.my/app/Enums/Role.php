<?php

namespace App\Enums;

enum Role: string
{
    case SUPER_ADMIN = 'SUPER_ADMIN';
    case ADMIN = 'ADMIN';
    case MARSHAL = 'MARSHAL';
    case CAPTAIN = 'CAPTAIN';

    public function requiresMfa(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::ADMIN], true);
    }

    public function label(): string
    {
        return __('roles.'.$this->value);
    }
}
