<?php

namespace App\Observers;

use App\Models\ContactReminder;
use App\Support\ApplicationCache;

class ContactReminderObserver
{
    public function saved(ContactReminder $reminder): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $reminder->tenant_id);
    }

    public function deleted(ContactReminder $reminder): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $reminder->tenant_id);
    }
}
