<?php

namespace App\Policies;

class SiteWorkerPaymentPolicy extends ContractorOwnedPolicy
{
    protected function permissionGroup(): string
    {
        return 'site_workers';
    }
}
