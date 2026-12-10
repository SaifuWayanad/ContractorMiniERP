<?php

namespace App\Policies;

class SiteWorkerAttendancePolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'site_workers';
    }
}
