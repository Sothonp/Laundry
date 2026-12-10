<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

/**
 * Employees can create orders and see history. Anything that rewrites or
 * reverses a financial record (edit, cancel) is admin-only.
 */
class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $user->isAdmin() && ! $transaction->isCancelled();
    }

    public function cancel(User $user, Transaction $transaction): bool
    {
        return $user->isAdmin() && ! $transaction->isCancelled();
    }
}
