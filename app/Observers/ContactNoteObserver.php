<?php

namespace App\Observers;

use App\Models\ContactNote;
use App\Support\ApplicationCache;

class ContactNoteObserver
{
    public function saved(ContactNote $note): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $note->tenant_id);
    }

    public function deleted(ContactNote $note): void
    {
        ApplicationCache::forgetDashboardForTenant((int) $note->tenant_id);
    }
}
