<?php

namespace App\Enums;

enum CardStatus: string
{
    use Transitions;

    case PENDING = 'PENDING';
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
    case REVOKED = 'REVOKED';
    case EXPIRED = 'EXPIRED';

    public static function transitions(): array
    {
        return [
            'PENDING' => [self::ACTIVE, self::REVOKED],
            'ACTIVE' => [self::SUSPENDED, self::REVOKED, self::EXPIRED, self::ACTIVE],
            'SUSPENDED' => [self::ACTIVE, self::REVOKED],
            'REVOKED' => [self::ACTIVE],
            'EXPIRED' => [],
        ];
    }
}
