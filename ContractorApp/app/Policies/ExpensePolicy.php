<?php

namespace App\Policies;

use App\Models\User;

class ExpensePolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'expenses';
    }

    public function create(User $user): bool
    {
        // Employee portal users can create their own employee expenses.
        if ($user->isEmployeePortal()) {
            return true;
        }

        return parent::create($user);
    }
}
