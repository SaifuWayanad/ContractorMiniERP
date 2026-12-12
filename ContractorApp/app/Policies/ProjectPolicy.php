<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectPolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'projects';
    }

    /** Employees can edit projects of the sections enabled for them, but never delete one. */
    public function update(User $user, Model $record): bool
    {
        $category = $record->getAttribute('category');

        if ($user->isEmployeePortal() && $category !== null && ! $user->portalAllows("{$category}_projects")) {
            return false;
        }

        return parent::update($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return ! $user->isEmployeePortal() && parent::delete($user, $record);
    }
}
