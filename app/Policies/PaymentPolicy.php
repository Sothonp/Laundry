<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Anyone signed in can record a payment they verified. Voiding or refunding one
 * changes the books, so it needs an admin.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function void(User $user, Payment $payment): bool
    {
        return $user->isAdmin() && $payment->isConfirmed();
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->isAdmin() && $payment->isConfirmed();
    }
}
