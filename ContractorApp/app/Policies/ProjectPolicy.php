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

    /**
     * Office and site projects are governed by their own permission groups, the same ones the
     * Office Projects and Site Projects pages check. Projects without a category use "projects".
     */
    protected function permission(string $ability, ?Model $record = null): string
    {
        return match ($record?->getAttribute('category')) {
            'office' => "office_projects.{$ability}",
            'site' => "site_projects.{$ability}",
            default => parent::permission($ability, $record),
        };
    }

    /** Whether the user may add a project to the given section (null for the general Projects list). */
    public function createIn(User $user, ?string $category): bool
    {
        if ($user->isEmployeePortal()) {
            return false;
        }

        $permission = in_array($category, ['office', 'site'], true) ? "{$category}_projects.create" : 'projects.create';

        return ($user->isAdmin() || $user->isContractorUser()) && $user->hasPermission($permission);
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
