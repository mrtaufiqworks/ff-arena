<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    use Transitions;

    case DRAFT = 'DRAFT';
    case PENDING_VERIFICATION = 'PENDING_VERIFICATION';
    case VERIFIED = 'VERIFIED';
    case REJECTED = 'REJECTED';

    public static function transitions(): array
    {
        return [
            'DRAFT' => [self::PENDING_VERIFICATION],
            'PENDING_VERIFICATION' => [self::VERIFIED, self::REJECTED],
            'VERIFIED' => [self::REJECTED],   // Admin reversal with reason only
            'REJECTED' => [],
        ];
    }
}
