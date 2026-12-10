<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

/** Employees only record expenses if an admin granted them that permission; editing is admin-only. */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canRecordExpenses();
    }

    public function create(User $user): bool
    {
        return $user->canRecordExpenses();
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->isAdmin() && ! $expense->isVoided();
    }

    public function void(User $user, Expense $expense): bool
    {
        return $user->isAdmin() && ! $expense->isVoided();
    }
}
