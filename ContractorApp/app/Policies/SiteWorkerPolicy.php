<?php

namespace App\Policies;

class SiteWorkerPolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'site_workers';
    }
}
