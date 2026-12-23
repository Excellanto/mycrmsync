<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\Crm\Concerns\ResolvesCrmApiContext;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CrmTask;
use App\Models\User;
use App\Services\Tasks\CrmTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group CRM
 *
 * Tasks stored in MysimConnect. GoHighLevel and Zoho tasks are created in that CRM as well.
 * A reminder is also a task (`is_reminder` true). A task created here is not a reminder.
 *
 * Requires `Authorization: Bearer <token>` from email OTP verify. `user_id` must match the authenticated user.
 *
 * @authenticated
 */
final class TaskController extends Controller
{
    use ResolvesCrmApiContext;

    public function __construct(
        private readonly CrmTaskService $tasks,
    ) {}

    /**
     * List tasks
     *
     * Includes reminder tasks. Tenant admins see every task in the company.
     * Other users see unassigned tasks and tasks assigned to them.
     * `voice_note` is the attached recording, or null when the task has none.
     *
     * @queryParam user_id int required Must match the authenticated user. Example: 1
     * @queryParam status string Optional. `open` (default), `in_progress`, `completed`, `cancelled`, or `all`. Example: open
     * @queryParam kind string Optional. `all` (default), `tasks`, or `reminders`. Example: reminders
     *
     * @response 200 {"success":true,"message":"OK","data":{"tasks":[]}}
     */
    public function index(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveCrmApiContext($request);

        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', [...CrmTask::STATUSES, 'all'])],
            'kind' => ['nullable', 'string', 'in:all,tasks,reminders'],
        ]);

        $tasks = $this->tasks->paginateForUser($user, [
            'status' => $data['status'] ?? CrmTask::STATUS_OPEN,
            'kind' => $data['kind'] ?? 'all',
            'tenant_id' => $tenant->id,
        ], 50);

        return ApiResponse::success([
            'tasks' => collect($tasks->items())->map(fn (CrmTask $task) => $this->tasks->payload($task))->values(),
        ]);
    }

    /**
     * Create a task
     *
     * This creates a task, not a reminder. GoHighLevel requires `contactId`. Zoho and SalesCaller allow a task without a contact.
     *
     * @bodyParam user_id int required Must match the authenticated user. Example: 1
     * @bodyParam title string required Task title. Example: Send the revised quote
     * @bodyParam body string Optional details. Example: Include the installation timeline.
     * @bodyParam due_at string required ISO 8601 due time. Example: 2026-10-04T15:00:00+05:30
     * @bodyParam contactId string CRM contact id. Required for GoHighLevel. Example: 8YoUU2pqEmnI8AoTSLhR
     * @bodyParam contact_name string Optional display name. Example: Jane Doe
     * @bodyParam voice_note file Optional recorded audio attached to this task (max 50 MB). Send as multipart/form-data.
     * @bodyParam voice_note_duration_sec int Optional length of the recording in seconds. Example: 18
     *
     * @response 200 {"success":true,"message":"Task saved.","data":{"task":{"id":"6ba7b810-9dad-11d1-80b4-00c04fd430c8","is_reminder":false,"status":"open","voice_note":{"file_name":"recording.webm","filetype":"webm","mime_type":"audio/webm","recording_url":"https://example.com/surl/ABCD1234","recording_url_long":"https://storage.example/recording.webm","fileshorturl":"https://example.com/surl/ABCD1234","fileslongurl":"https://storage.example/recording.webm","duration_sec":18,"is_audio":true}}}}
     */
    public function store(Request $request): JsonResponse
    {
        ['user' => $user, 'tenant' => $tenant] = $this->resolveCrmApiContext($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'due_at' => ['required', 'date'],
            'contactId' => ['nullable', 'string', 'max:191'],
            'contact_id' => ['nullable', 'string', 'max:191'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/*,video/mp4,video/webm,application/octet-stream,application/ogg', 'max:51200'],
            'voice_note_duration_sec' => ['nullable', 'integer', 'min:0', 'max:7200'],
        ]);

        $create = [
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'due_at' => $data['due_at'],
            'contact_id' => $data['contactId'] ?? $data['contact_id'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
        ];
        if ($request->exists('assignee_ids')) {
            $create['assignee_ids'] = $data['assignee_ids'] ?? [];
        }
        if ($request->exists('status')) {
            $create['status'] = $data['status'] ?? CrmTask::STATUS_OPEN;
        }
        if ($request->hasFile('voice_note')) {
            $create['voice_note'] = $request->file('voice_note');
            $create['voice_note_duration_sec'] = $data['voice_note_duration_sec'] ?? null;
        }

        $task = $this->tasks->create($user, $tenant, $create);

        return ApiResponse::success([
            'task' => $this->tasks->payload($task),
        ], 'Task saved.');
    }

    /**
     * Update a task
     *
     * Reminder tasks cannot be edited here. Change those from the contact note.
     *
     * @bodyParam user_id int required Must match the authenticated user. Example: 1
     * @bodyParam taskId string required Task id. Example: 6ba7b810-9dad-11d1-80b4-00c04fd430c8
     * @bodyParam title string required Task title. Example: Send the revised quote
     * @bodyParam body string Optional details. Example: Include the installation timeline.
     * @bodyParam due_at string required ISO 8601 due time. Example: 2026-10-04T15:00:00+05:30
     * @bodyParam contactId string Optional CRM contact id. Example: 8YoUU2pqEmnI8AoTSLhR
     * @bodyParam contact_name string Optional display name. Example: Jane Doe
     * @bodyParam voice_note file Optional replacement recording (max 50 MB). Send as multipart/form-data.
     * @bodyParam voice_note_duration_sec int Optional length of the replacement recording in seconds. Example: 18
     * @bodyParam remove_voice_note boolean Optional. Set true to remove the current voice note when no new file is sent.
     */
    public function update(Request $request): JsonResponse
    {
        ['user' => $user] = $this->resolveCrmApiContext($request);
        $task = $this->authorizedTask($request, $user);

        if ($task->is_assignment && ! $request->filled('due_at')) {
            $request->merge(['due_at' => null]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'due_at' => [$task->is_assignment ? 'nullable' : 'required', 'date'],
            'contactId' => ['nullable', 'string', 'max:191'],
            'contact_id' => ['nullable', 'string', 'max:191'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/*,video/mp4,video/webm,application/octet-stream,application/ogg', 'max:51200'],
            'voice_note_duration_sec' => ['nullable', 'integer', 'min:0', 'max:7200'],
            'remove_voice_note' => ['sometimes', 'boolean'],
        ]);

        $payload = [
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'due_at' => $data['due_at'] ?? null,
        ];

        if ($request->exists('contactId') || $request->exists('contact_id')) {
            $payload['contact_id'] = $data['contactId'] ?? $data['contact_id'] ?? null;
        }

        if ($request->exists('contact_name')) {
            $payload['contact_name'] = $data['contact_name'] ?? '';
        }

        if ($request->exists('assignee_ids')) {
            $payload['assignee_ids'] = $data['assignee_ids'] ?? [];
        }
        if ($request->exists('status')) {
            $payload['status'] = $data['status'] ?? CrmTask::STATUS_OPEN;
        }
        if ($request->hasFile('voice_note')) {
            $payload['voice_note'] = $request->file('voice_note');
            $payload['voice_note_duration_sec'] = $data['voice_note_duration_sec'] ?? null;
        } elseif ($request->boolean('remove_voice_note')) {
            $payload['remove_voice_note'] = true;
        }

        $updated = $this->tasks->update($user, $task, $payload);

        return ApiResponse::success([
            'task' => $this->tasks->payload($updated),
        ], 'Task updated.');
    }

    /**
     * Change a task status
     *
     * @bodyParam user_id int required Must match the authenticated user. Example: 1
     * @bodyParam taskId string required Task id. Example: 6ba7b810-9dad-11d1-80b4-00c04fd430c8
     * @bodyParam status string required `open`, `in_progress`, `completed`, or `cancelled`. Example: in_progress
     */
    public function status(Request $request): JsonResponse
    {
        ['user' => $user] = $this->resolveCrmApiContext($request);
        $task = $this->authorizedTask($request, $user);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
        ]);

        $updated = $this->tasks->setStatus($user, $task, $data['status']);

        return ApiResponse::success([
            'task' => $this->tasks->payload($updated),
        ], 'Task status updated.');
    }

    public function complete(Request $request): JsonResponse
    {
        ['user' => $user] = $this->resolveCrmApiContext($request);
        $task = $this->authorizedTask($request, $user);
        $updated = $this->tasks->complete($user, $task);

        return ApiResponse::success([
            'task' => $this->tasks->payload($updated),
        ], 'Task completed.');
    }

    private function authorizedTask(Request $request, User $user): CrmTask
    {
        $data = $request->validate([
            'taskId' => ['nullable', 'uuid'],
            'task_id' => ['nullable', 'uuid'],
            'taskid' => ['nullable', 'uuid'],
        ]);

        $id = trim((string) ($data['taskId'] ?? $data['task_id'] ?? $data['taskid'] ?? ''));
        if ($id === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'taskId' => ['The taskId field is required.'],
            ]);
        }

        $query = CrmTask::query()->whereKey($id);
        if (! $user->isMaster()) {
            $query->where('tenant_id', $user->tenant_id);
        }

        $task = $query->firstOrFail();
        $this->tasks->assertCanManage($user, $task);

        return $task;
    }
}
