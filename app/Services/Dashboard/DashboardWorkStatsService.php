<?php

namespace App\Services\Dashboard;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\ContactReminder;
use App\Models\CrmTask;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class DashboardWorkStatsService
{
    /**
     * @return array<string, mixed>
     */
    public function build(User $user, Carbon $start, Carbon $end, bool $isMyCrmSync): array
    {
        $tenantId = (int) $user->tenant_id;
        $isAdmin = $user->isTenantAdmin();

        return [
            'viewer' => $isAdmin ? 'tenant_admin' : 'tenant_user',
            'contacts' => $isMyCrmSync ? $this->contactStats($user, $tenantId, $start, $end, $isAdmin) : null,
            'tasks' => $this->taskStats($user, $tenantId, $start, $end, $isAdmin),
            'reminders' => $this->reminderStats($user, $tenantId, $isAdmin),
            'by_user' => $isAdmin ? $this->userWorkload($tenantId, $start, $end, $isMyCrmSync) : [],
            'users_without_contacts' => $isAdmin && $isMyCrmSync ? $this->usersWithoutContacts($tenantId) : [],
            'users_with_overdue' => $isAdmin ? $this->usersWithOverdue($tenantId) : [],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function contactStats(User $user, int $tenantId, Carbon $start, Carbon $end, bool $isAdmin): array
    {
        $query = Contact::query()->forTenantId($tenantId);

        if (! $isAdmin) {
            $query->visibleTo($user)->where('assigned_to', $user->id);
        }

        $total = (clone $query)->count();
        $assigned = $isAdmin
            ? (clone $query)->whereNotNull('assigned_to')->count()
            : $total;
        $unassigned = $isAdmin
            ? Contact::query()->forTenantId($tenantId)->whereNull('assigned_to')->count()
            : 0;

        $withoutNotes = (clone $query)->whereDoesntHave('notes')->count();
        $calledIds = $this->contactIdsCalledInPeriod($tenantId, $start, $end);
        $withoutRecentCall = $calledIds->isEmpty()
            ? $total
            : (clone $query)->whereNotIn('id', $calledIds->all())->count();

        return [
            'total' => $isAdmin ? Contact::query()->forTenantId($tenantId)->count() : $total,
            'assigned' => $assigned,
            'unassigned' => $unassigned,
            'assigned_to_me' => Contact::query()->forTenantId($tenantId)->where('assigned_to', $user->id)->count(),
            'without_notes' => $withoutNotes,
            'without_recent_call' => $withoutRecentCall,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function taskStats(User $user, int $tenantId, Carbon $start, Carbon $end, bool $isAdmin): array
    {
        $query = $this->taskQuery($tenantId, $isAdmin ? null : (int) $user->id);

        return [
            'open' => (clone $query)->where('status', CrmTask::STATUS_OPEN)->count(),
            'in_progress' => (clone $query)->where('status', CrmTask::STATUS_IN_PROGRESS)->count(),
            'completed' => $this->completedInPeriod(clone $query, $start, $end),
            'overdue' => $this->overdueQuery(clone $query)->count(),
            'due_today' => $this->dueTodayQuery(clone $query)->count(),
            'unassigned' => $this->unassignedActiveCount($tenantId),
            'sync_failed' => $isAdmin
                ? (clone $query)->whereNotNull('sync_error')->where('sync_error', '!=', '')->count()
                : 0,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function reminderStats(User $user, int $tenantId, bool $isAdmin): array
    {
        $query = ContactReminder::query()
            ->where('tenant_id', $tenantId)
            ->where('status', ContactReminder::STATUS_PENDING);

        if (! $isAdmin) {
            $query->where('user_id', $user->id);
        }

        $now = now();
        $startOfTomorrow = now()->addDay()->startOfDay();

        $pending = (clone $query)->count();
        $overdue = (clone $query)->where('remind_at', '<', $now)->count();
        $today = (clone $query)
            ->where('remind_at', '>=', $now)
            ->where('remind_at', '<', $startOfTomorrow)
            ->count();
        $later = max(0, $pending - $overdue - $today);

        return [
            'pending' => $pending,
            'overdue' => $overdue,
            'today' => $today,
            'later' => $later,
        ];
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function userWorkload(int $tenantId, Carbon $start, Carbon $end, bool $isMyCrmSync): array
    {
        $users = User::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $contactCounts = $isMyCrmSync
            ? Contact::query()
                ->forTenantId($tenantId)
                ->whereNotNull('assigned_to')
                ->selectRaw('assigned_to, COUNT(*) as count')
                ->groupBy('assigned_to')
                ->pluck('count', 'assigned_to')
            : collect();

        $open = $this->assigneeStatusCounts($tenantId, CrmTask::STATUS_OPEN);
        $inProgress = $this->assigneeStatusCounts($tenantId, CrmTask::STATUS_IN_PROGRESS);
        $completed = $this->assigneeCompletedCounts($tenantId, $start, $end);
        $overdue = $this->assigneeOverdueCounts($tenantId);

        return $users->map(fn (User $user) => [
            'user_id' => (int) $user->id,
            'name' => (string) $user->name,
            'contacts' => (int) ($contactCounts[$user->id] ?? 0),
            'open' => (int) ($open[$user->id] ?? 0),
            'in_progress' => (int) ($inProgress[$user->id] ?? 0),
            'completed' => (int) ($completed[$user->id] ?? 0),
            'overdue' => (int) ($overdue[$user->id] ?? 0),
        ])->all();
    }

    /**
     * @return list<array{user_id: int, name: string}>
     */
    private function usersWithoutContacts(int $tenantId): array
    {
        $assignedIds = Contact::query()
            ->forTenantId($tenantId)
            ->whereNotNull('assigned_to')
            ->distinct()
            ->pluck('assigned_to');

        return User::query()
            ->where('tenant_id', $tenantId)
            ->when($assignedIds->isNotEmpty(), fn (Builder $query) => $query->whereNotIn('id', $assignedIds))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
            ])
            ->all();
    }

    /**
     * @return list<array{user_id: int, name: string, overdue: int}>
     */
    private function usersWithOverdue(int $tenantId): array
    {
        $counts = $this->assigneeOverdueCounts($tenantId);

        $rows = User::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'overdue' => (int) ($counts[$user->id] ?? 0),
            ])
            ->sortByDesc('overdue')
            ->values();

        $unassignedOverdue = $this->overdueQuery(
            CrmTask::query()
                ->where('tenant_id', $tenantId)
                ->where('is_reminder', false)
        )->whereDoesntHave('assignees')->count();

        if ($unassignedOverdue > 0) {
            $rows->push([
                'user_id' => 0,
                'name' => 'Common Task',
                'overdue' => $unassignedOverdue,
            ]);
        }

        return $rows->all();
    }

    /**
     * @return Builder<CrmTask>
     */
    private function taskQuery(int $tenantId, ?int $assigneeId): Builder
    {
        $query = CrmTask::query()
            ->where('tenant_id', $tenantId)
            ->where('is_reminder', false);

        if ($assigneeId !== null) {
            $query->whereHas('assignees', function (Builder $assigned) use ($assigneeId): void {
                $assigned->where('users.id', $assigneeId);
            });
        }

        return $query;
    }

    /**
     * @param  Builder<CrmTask>  $query
     */
    private function completedInPeriod(Builder $query, Carbon $start, Carbon $end): int
    {
        return $query
            ->where('status', CrmTask::STATUS_COMPLETED)
            ->where(function (Builder $completed) use ($start, $end): void {
                $completed->whereBetween('completed_at', [$start, $end])
                    ->orWhere(function (Builder $fallback) use ($start, $end): void {
                        $fallback->whereNull('completed_at')->whereBetween('updated_at', [$start, $end]);
                    });
            })
            ->count();
    }

    /**
     * @param  Builder<CrmTask>  $query
     * @return Builder<CrmTask>
     */
    private function overdueQuery(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [CrmTask::STATUS_OPEN, CrmTask::STATUS_IN_PROGRESS])
            ->where('due_at', '<', now());
    }

    /**
     * @param  Builder<CrmTask>  $query
     * @return Builder<CrmTask>
     */
    private function dueTodayQuery(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [CrmTask::STATUS_OPEN, CrmTask::STATUS_IN_PROGRESS])
            ->whereBetween('due_at', [now()->startOfDay(), now()->endOfDay()]);
    }

    private function unassignedActiveCount(int $tenantId): int
    {
        return CrmTask::query()
            ->where('tenant_id', $tenantId)
            ->where('is_reminder', false)
            ->whereIn('status', [CrmTask::STATUS_OPEN, CrmTask::STATUS_IN_PROGRESS])
            ->whereDoesntHave('assignees')
            ->count();
    }

    /**
     * @return Collection<int, int>
     */
    private function assigneeStatusCounts(int $tenantId, string $status): Collection
    {
        return $this->assigneeCounts(
            CrmTask::query()
                ->where('tenant_id', $tenantId)
                ->where('is_reminder', false)
                ->where('status', $status)
        );
    }

    /**
     * @return Collection<int, int>
     */
    private function assigneeCompletedCounts(int $tenantId, Carbon $start, Carbon $end): Collection
    {
        return $this->assigneeCounts(
            CrmTask::query()
                ->where('tenant_id', $tenantId)
                ->where('is_reminder', false)
                ->where('status', CrmTask::STATUS_COMPLETED)
                ->where(function (Builder $completed) use ($start, $end): void {
                    $completed->whereBetween('completed_at', [$start, $end])
                        ->orWhere(function (Builder $fallback) use ($start, $end): void {
                            $fallback->whereNull('completed_at')->whereBetween('updated_at', [$start, $end]);
                        });
                })
        );
    }

    /**
     * @return Collection<int, int>
     */
    private function assigneeOverdueCounts(int $tenantId): Collection
    {
        return $this->assigneeCounts(
            $this->overdueQuery(
                CrmTask::query()
                    ->where('tenant_id', $tenantId)
                    ->where('is_reminder', false)
            )
        );
    }

    /**
     * @param  Builder<CrmTask>  $query
     * @return Collection<int, int>
     */
    private function assigneeCounts(Builder $query): Collection
    {
        $counts = collect();

        $query->with('assignees:id')->get(['id'])->each(function (CrmTask $task) use ($counts): void {
            foreach ($task->assignees as $assignee) {
                $userId = (int) $assignee->id;
                $counts[$userId] = (int) ($counts[$userId] ?? 0) + 1;
            }
        });

        return $counts;
    }

    /**
     * @return Collection<int, string>
     */
    private function contactIdsCalledInPeriod(int $tenantId, Carbon $start, Carbon $end): Collection
    {
        return CallLog::query()
            ->forTenantId($tenantId)
            ->whereRaw('COALESCE(started_at, created_at) >= ?', [$start])
            ->whereRaw('COALESCE(started_at, created_at) <= ?', [$end])
            ->whereNotNull('contact_id')
            ->where('contact_id', '!=', '')
            ->distinct()
            ->pluck('contact_id');
    }
}
