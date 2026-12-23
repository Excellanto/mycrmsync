<?php

namespace App\Console\Commands;

use App\Services\Tasks\ContactAssignmentTaskService;
use Illuminate\Console\Command;

class BackfillContactAssignmentTasksCommand extends Command
{
    protected $signature = 'tasks:backfill-assignments';

    protected $description = 'Create open tasks for SalesCaller contacts that are already assigned';

    public function handle(ContactAssignmentTaskService $assignmentTasks): int
    {
        $created = $assignmentTasks->backfill();
        $this->info("Created {$created} assignment task(s).");

        return self::SUCCESS;
    }
}
