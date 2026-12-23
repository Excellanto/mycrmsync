<?php

namespace App\Services\Tasks;

use App\Models\Contact;
use App\Models\CrmTask;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

final class ContactAssignmentTaskService
{
    public function __construct(
        private readonly CrmTaskService $tasks,
    ) {}

    public function sync(Contact $contact, ?int $previousAssignedTo, ?User $actor = null): void
    {
        $currentAssignedTo = $contact->assigned_to !== null ? (int) $contact->assigned_to : null;

        if ($previousAssignedTo === $currentAssignedTo) {
            $this->refreshOpenTaskCopy($contact);

            return;
        }

        $this->cancelOpenTasks($contact);

        if ($currentAssignedTo !== null) {
            $this->createOpenTask($contact, $currentAssignedTo, $actor);
        }
    }

    public function deleteForContact(Contact $contact): void
    {
        CrmTask::query()
            ->where('tenant_id', $contact->tenant_id)
            ->where('contact_id', (string) $contact->id)
            ->where('is_assignment', true)
            ->delete();
    }

    public function backfill(): int
    {
        $created = 0;
        $tenantIds = Tenant::query()
            ->where('integration->slug', 'mycrmsync')
            ->pluck('id');

        if ($tenantIds->isEmpty()) {
            return 0;
        }

        Contact::query()
            ->whereIn('tenant_id', $tenantIds)
            ->whereNotNull('assigned_to')
            ->orderBy('id')
            ->each(function (Contact $contact) use (&$created): void {
                if ($this->hasCurrentAssignmentTask($contact)) {
                    $this->refreshOpenTaskCopy($contact);

                    return;
                }

                $this->createOpenTask($contact, (int) $contact->assigned_to, null);
                $created++;
            });

        return $created;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payloadsForContact(Contact $contact, ?User $viewer = null): array
    {
        return $this->openTasksForContact($contact)
            ->map(fn (CrmTask $task) => $this->tasks->payload($task, $viewer))
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, CrmTask>
     */
    public function openTasksForContact(Contact $contact): Collection
    {
        return CrmTask::query()
            ->with(['user:id,name', 'assignees:id,name'])
            ->where('tenant_id', $contact->tenant_id)
            ->where('contact_id', (string) $contact->id)
            ->where('is_assignment', true)
            ->whereIn('status', [CrmTask::STATUS_OPEN, CrmTask::STATUS_IN_PROGRESS])
            ->orderByDesc('created_at')
            ->get();
    }

    private function hasCurrentAssignmentTask(Contact $contact): bool
    {
        $assigneeId = (int) $contact->assigned_to;

        return CrmTask::query()
            ->where('tenant_id', $contact->tenant_id)
            ->where('contact_id', (string) $contact->id)
            ->where('is_assignment', true)
            ->where('user_id', $assigneeId)
            ->where('status', '!=', CrmTask::STATUS_CANCELLED)
            ->exists();
    }

    private function cancelOpenTasks(Contact $contact): void
    {
        $this->openTasksForContact($contact)->each(function (CrmTask $task): void {
            $task->update([
                'status' => CrmTask::STATUS_CANCELLED,
                'completed_at' => $task->completed_at ?? now(),
            ]);
        });
    }

    private function refreshOpenTaskCopy(Contact $contact): void
    {
        $name = $this->contactName($contact);

        $this->openTasksForContact($contact)->each(function (CrmTask $task) use ($contact, $name): void {
            $task->update([
                'contact_name' => $name,
                'title' => $this->titleFor($name),
                'body' => $this->bodyFor($contact),
            ]);
        });
    }

    private function createOpenTask(Contact $contact, int $assigneeId, ?User $actor): CrmTask
    {
        $name = $this->contactName($contact);
        $task = CrmTask::query()->create([
            'tenant_id' => $contact->tenant_id,
            'user_id' => $assigneeId,
            'created_by' => $actor?->id ?? $assigneeId,
            'contact_id' => (string) $contact->id,
            'contact_name' => $name,
            'title' => $this->titleFor($name),
            'body' => $this->bodyFor($contact),
            'due_at' => null,
            'is_reminder' => false,
            'is_assignment' => true,
            'status' => CrmTask::STATUS_OPEN,
        ]);

        $task->assignees()->sync([$assigneeId]);

        return $task;
    }

    private function contactName(Contact $contact): string
    {
        $name = trim($contact->first_name.' '.$contact->last_name);
        if ($name !== '') {
            return $name;
        }

        $email = trim((string) $contact->email);
        if ($email !== '') {
            return $email;
        }

        $phone = trim((string) $contact->phone);

        return $phone !== '' ? $phone : 'this contact';
    }

    private function titleFor(string $contactName): string
    {
        return 'Follow up with '.$contactName;
    }

    private function bodyFor(Contact $contact): string
    {
        $contact->loadMissing('assignedUser:id,name');
        $assignee = trim((string) ($contact->assignedUser?->name ?? ''));

        return $assignee !== ''
            ? 'Assigned to '.$assignee.'.'
            : 'This contact was assigned.';
    }
}
