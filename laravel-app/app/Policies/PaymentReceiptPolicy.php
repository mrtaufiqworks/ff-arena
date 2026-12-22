<?php

namespace App\Policies;

use App\Models\PaymentReceipt;
use App\Models\User;

class PaymentReceiptPolicy
{
    public function delete(User $user, PaymentReceipt $r): bool
    {
        return $r->team->captain_user_id === $user->id;
    }

    public function verify(User $user, PaymentReceipt $r): bool
    {
        return $user->hasPermission('payments.verify');
    }
}
