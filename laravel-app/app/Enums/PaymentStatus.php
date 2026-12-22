<?php

namespace App\Enums;

/** Team-level payment status, always derived from verified receipts (never set by hand). */
enum PaymentStatus: string
{
    case UNPAID = 'UNPAID';
    case PENDING_VERIFICATION = 'PENDING_VERIFICATION';
    case PARTIALLY_PAID = 'PARTIALLY_PAID';
    case VERIFIED = 'VERIFIED';
    case REJECTED = 'REJECTED';
    case OVERPAID = 'OVERPAID';
    case REFUNDED = 'REFUNDED';

    public function label(): string
    {
        return __('status.'.$this->value);
    }
}
