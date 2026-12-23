<?php

namespace App\Observers;

use App\Models\CrmTask;
use App\Support\ApplicationCache;

class CrmTaskObserver
{
    public function saved(CrmTask $task): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $task->tenant_id);
    }

    public function deleted(CrmTask $task): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $task->tenant_id);
    }
}
