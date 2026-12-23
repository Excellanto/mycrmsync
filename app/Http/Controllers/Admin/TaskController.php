<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\CrmApiClientResolver;
use App\Models\CrmTask;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tasks\CrmTaskService;
use App\Services\Tasks\TaskVoiceNoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class TaskController extends Controller
{
    public function __construct(
        private readonly CrmTaskService $tasks,
        private readonly TaskVoiceNoteService $voiceNotes,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $view = (string) $request->query('view', 'table');
        if (! in_array($view, ['table', 'kanban'], true)) {
            $view = 'table';
        }

        $filters = [
            'status' => $view === 'kanban'
                ? 'all'
                : (string) $request->query('status', CrmTask::STATUS_OPEN),
            'kind' => (string) $request->query('kind', 'all'),
            'tenant_id' => $request->query('tenant_id'),
            'view' => $view,
        ];

        $tenant = $this->resolveTenant($user, $filters['tenant_id']);
        $listFilters = [
            ...$filters,
            'tenant_id' => $tenant?->id,
        ];

        if ($tenant === null) {
            $tasks = CrmTask::query()->whereRaw('0 = 1')->paginate(20);
            $taskPayload = $tasks->through(fn (CrmTask $task) => $this->tasks->payload($task, $user));
        } elseif ($view === 'kanban') {
            $taskPayload = [
                'data' => $this->tasks->listForUser($user, $listFilters)
                    ->map(fn (CrmTask $task) => $this->tasks->payload($task, $user))
                    ->values(),
                'links' => [],
            ];
        } else {
            $taskPayload = $this->tasks->paginateForUser($user, $listFilters)
                ->through(fn (CrmTask $task) => $this->tasks->payload($task, $user));
        }

        return Inertia::render('Admin/Tasks/Index', [
            'tasks' => $taskPayload,
            'filters' => [
                'status' => $filters['status'],
                'kind' => $filters['kind'],
                'tenant_id' => $tenant?->id,
                'view' => $view,
            ],
            'tenants' => $user->isMaster()
                ? Tenant::query()->orderBy('company_name')->get(['id', 'company_name'])
                : [],
            'contactRequired' => $tenant !== null && $this->tasks->contactRequired($tenant),
            'crmLabel' => $tenant !== null ? $this->crmLabel($tenant) : '',
            'canCreate' => $user->can('tasks.create'),
            'canUpdate' => $user->can('tasks.update'),
            'users' => $tenant === null
                ? []
                : User::query()
                    ->where('tenant_id', $tenant->id)
                    ->orderBy('name')
                    ->get(['id', 'name']),
        ]);
    }

    public function searchContacts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tenant_id' => ['nullable', 'integer'],
        ]);

        $tenant = $this->resolveTenant($user, $data['tenant_id'] ?? null);
        if ($tenant === null) {
            throw ValidationException::withMessages([
                'tenant_id' => ['Choose a company first.'],
            ]);
        }

        return response()->json([
            'contacts' => $this->tasks->searchContacts($tenant, (string) ($data['q'] ?? ''), $user),
        ]);
    }

    public function transcript(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $user->can('tasks.create') && ! $user->can('tasks.update')) {
            abort(403);
        }

        $data = $request->validate([
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/*,video/mp4,video/webm,application/octet-stream,application/ogg', 'max:51200'],
            'task_id' => ['nullable', 'uuid'],
            'tenant_id' => ['nullable', 'integer'],
        ]);

        set_time_limit(120);

        try {
            if ($request->hasFile('voice_note')) {
                $tenant = $this->resolveTenant($user, $data['tenant_id'] ?? null);
                if ($tenant === null) {
                    throw ValidationException::withMessages([
                        'tenant_id' => ['Choose a company first.'],
                    ]);
                }

                $result = $this->voiceNotes->transcribeUpload($tenant, $request->file('voice_note'));
            } elseif (! empty($data['task_id'])) {
                $task = CrmTask::query()->findOrFail($data['task_id']);
                $this->tasks->assertCanManage($user, $task);
                $result = $this->voiceNotes->transcribeStored($task);
            } else {
                throw ValidationException::withMessages([
                    'voice_note' => ['Record or keep a voice note before getting the transcript.'],
                ]);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            $status = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 502;

            return response()->json([
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Could not transcribe the voice note.',
            ], $status);
        }

        $transcription = trim((string) ($result['transcription'] ?? ''));
        if ($transcription === '') {
            throw ValidationException::withMessages([
                'voice_note' => ['The voice note had no speech to transcribe.'],
            ]);
        }

        return response()->json([
            'transcription' => $transcription,
            'duration_sec' => $result['duration_sec'] ?? null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'due_at' => ['required', 'date'],
            'contact_id' => ['nullable', 'string', 'max:191'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'tenant_id' => ['nullable', 'integer'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/*,video/mp4,video/webm,application/octet-stream,application/ogg', 'max:51200'],
            'voice_note_duration_sec' => ['nullable', 'integer', 'min:0', 'max:7200'],
        ]);

        $tenant = $this->resolveTenant($user, $data['tenant_id'] ?? null);
        if ($tenant === null) {
            throw ValidationException::withMessages([
                'tenant_id' => ['Choose a company first.'],
            ]);
        }

        $task = $this->tasks->create($user, $tenant, $data);

        return response()->json([
            'task' => $this->tasks->payload($task),
        ]);
    }

    public function update(Request $request, CrmTask $task): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        if ($task->is_assignment && ! $request->filled('due_at')) {
            $request->merge(['due_at' => null]);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'due_at' => [$task->is_assignment ? 'nullable' : 'required', 'date'],
            'contact_id' => ['nullable', 'string', 'max:191'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
            'voice_note' => ['nullable', 'file', 'mimetypes:audio/*,video/mp4,video/webm,application/octet-stream,application/ogg', 'max:51200'],
            'voice_note_duration_sec' => ['nullable', 'integer', 'min:0', 'max:7200'],
            'remove_voice_note' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->tasks->update($user, $task, $data);

        return response()->json([
            'task' => $this->tasks->payload($updated),
        ]);
    }

    public function status(Request $request, CrmTask $task): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', CrmTask::STATUSES)],
        ]);

        $updated = $this->tasks->setStatus($user, $task, $data['status']);

        return response()->json([
            'task' => $this->tasks->payload($updated),
        ]);
    }

    public function destroy(CrmTask $task): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->tasks->destroy($user, $task);

        return response()->json(['ok' => true]);
    }

    public function complete(CrmTask $task): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $updated = $this->tasks->complete($user, $task);

        return response()->json([
            'task' => $this->tasks->payload($updated),
        ]);
    }

    private function resolveTenant(User $user, mixed $tenantId): ?Tenant
    {
        if ($user->isMaster()) {
            $id = (int) $tenantId;
            if ($id <= 0) {
                return null;
            }

            return Tenant::query()->findOrFail($id);
        }

        if ($user->tenant_id === null) {
            return null;
        }

        return Tenant::query()->findOrFail($user->tenant_id);
    }

    private function crmLabel(Tenant $tenant): string
    {
        return match (CrmApiClientResolver::slugForTenant($tenant)) {
            CrmApiClientResolver::SLUG_GOHIGHLEVEL => 'GoHighLevel',
            CrmApiClientResolver::SLUG_ZOHO => 'Zoho',
            CrmApiClientResolver::SLUG_MYCRMSYNC => 'SalesCaller',
            default => 'CRM',
        };
    }
}
