<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WorkPolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'works';
    }

    public function delete(User $user, Model $record): bool
    {
        return ! $user->isEmployeePortal() && parent::delete($user, $record);
    }
}
