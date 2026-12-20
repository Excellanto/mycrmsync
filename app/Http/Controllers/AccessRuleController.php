<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\AccessRules\AccessRuleService;
use App\Support\AccessRuleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccessRuleController extends Controller
{
    public function __construct(
        private AccessRuleService $accessRules,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->accessRules->canManage($actor), 403);

        $tenant = $this->resolveTenant($request, $actor);
        $roleSlug = $request->string('role')->toString();
        if (! in_array($roleSlug, [AccessRuleCatalog::ROLE_TENANT_ADMIN, AccessRuleCatalog::ROLE_TENANT_USER], true)) {
            $roleSlug = AccessRuleCatalog::ROLE_TENANT_USER;
        }

        $selectedUser = null;
        $userId = $request->integer('user_id');
        if ($tenant !== null && $userId > 0) {
            $selectedUser = User::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($userId)
                ->first();
        }

        return Inertia::render('Admin/AccessRules/Index', [
            'isMaster' => $actor->isMaster(),
            'tenants' => $actor->isMaster()
                ? Tenant::query()->orderBy('company_name')->get(['id', 'company_name'])
                : [],
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'company_name' => $tenant->company_name,
            ] : null,
            'role' => $roleSlug,
            'roles' => [
                ['slug' => AccessRuleCatalog::ROLE_TENANT_ADMIN, 'name' => 'Tenant Admin'],
                ['slug' => AccessRuleCatalog::ROLE_TENANT_USER, 'name' => 'Tenant User'],
            ],
            'tenantRules' => $tenant ? $this->accessRules->tenantRoleRows($tenant, $roleSlug) : [],
            'users' => $tenant
                ? $this->accessRules->usersForTenant((int) $tenant->id)->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->roles->pluck('name')->first(),
                ])->values()
                : [],
            'selectedUser' => $selectedUser ? [
                'id' => $selectedUser->id,
                'name' => $selectedUser->name,
                'email' => $selectedUser->email,
            ] : null,
            'userRules' => $selectedUser ? $this->accessRules->userRows($selectedUser) : [],
            'tab' => $request->string('tab')->toString() === 'user' ? 'user' : 'tenant',
        ]);
    }

    public function updateTenant(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->accessRules->canManage($actor), 403);

        $data = $request->validate([
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'role' => ['required', 'in:tenant_admin,tenant_user'],
            'rules' => ['required', 'array'],
            'rules.*' => ['boolean'],
        ]);

        $tenant = $this->resolveTenant($request, $actor, $data['tenant_id'] ?? null);
        abort_unless($tenant instanceof Tenant, 403);

        $this->accessRules->saveTenantRole($tenant, $data['role'], $data['rules']);

        return redirect()
            ->route('admin.access-rules.index', [
                'tenant_id' => $actor->isMaster() ? $tenant->id : null,
                'role' => $data['role'],
                'tab' => 'tenant',
            ])
            ->with('success', 'Company access rules saved.');
    }

    public function updateUser(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->accessRules->canManage($actor), 403);

        $data = $request->validate([
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'rules' => ['required', 'array'],
            'rules.*' => ['nullable', 'boolean'],
        ]);

        $tenant = $this->resolveTenant($request, $actor, $data['tenant_id'] ?? null);
        abort_unless($tenant instanceof Tenant, 403);

        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($data['user_id'])
            ->firstOrFail();

        $this->accessRules->saveUser($user, $data['rules']);

        return redirect()
            ->route('admin.access-rules.index', [
                'tenant_id' => $actor->isMaster() ? $tenant->id : null,
                'user_id' => $user->id,
                'tab' => 'user',
            ])
            ->with('success', 'User access rules saved.');
    }

    private function resolveTenant(Request $request, User $actor, mixed $tenantId = null): ?Tenant
    {
        if (! $actor->isMaster()) {
            if ($actor->tenant_id === null) {
                return null;
            }

            return Tenant::query()->find($actor->tenant_id);
        }

        $id = $tenantId ?? $request->integer('tenant_id');
        if ($id > 0) {
            return Tenant::query()->find($id);
        }

        return Tenant::query()->orderBy('company_name')->first();
    }
}
