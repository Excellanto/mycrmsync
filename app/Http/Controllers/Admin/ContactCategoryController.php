<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Connectors\MyCrmSync\MyCrmSyncCrmUsersConnector;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contacts\ContactCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactCategoryController extends Controller
{
    public function __construct(
        private ContactCategoryService $categories,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('contact-categories.view'), 403);

        /** @var User $user */
        $user = Auth::user();
        $tenant = $this->resolveTenant($request, $user);

        return Inertia::render('Admin/ContactCategories/Index', [
            'categories' => $tenant ? $this->categories->list($tenant) : [],
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'company_name' => $tenant->company_name,
            ] : null,
            'tenants' => $user->isMaster() ? $this->tenantOptions() : null,
            'canCreate' => $user->can('contact-categories.create'),
            'canUpdate' => $user->can('contact-categories.update'),
            'canDelete' => $user->can('contact-categories.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('contact-categories.create'), 403);

        /** @var User $user */
        $user = Auth::user();
        $tenant = $this->requireTenant($request, $user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $this->categories->create($tenant, $data['name']);

        return $this->backToIndex($request, $tenant)->with('success', 'Contact category added.');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('contact-categories.update'), 403);

        /** @var User $user */
        $user = Auth::user();
        $tenant = $this->requireTenant($request, $user);
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $this->categories->update($tenant, (int) $data['id'], $data['name']);

        return $this->backToIndex($request, $tenant)->with('success', 'Contact category updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('contact-categories.delete'), 403);

        /** @var User $user */
        $user = Auth::user();
        $tenant = $this->requireTenant($request, $user);
        $data = $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $this->categories->delete($tenant, (int) $data['id']);

        return $this->backToIndex($request, $tenant)->with('success', 'Contact category removed.');
    }

    private function requireTenant(Request $request, User $user): Tenant
    {
        $tenant = $this->resolveTenant($request, $user);

        if ($tenant === null) {
            throw ValidationException::withMessages([
                'tenant_id' => ['No SalesCaller company is configured.'],
            ]);
        }

        return $tenant;
    }

    private function resolveTenant(Request $request, User $user): ?Tenant
    {
        if ($user->isMaster()) {
            $tenantId = $request->integer('tenant_id');

            if ($tenantId <= 0) {
                return $this->myCrmSyncTenants()->first();
            }

            $tenant = Tenant::query()->findOrFail($tenantId);
            $this->categories->assertMyCrmSyncTenant($tenant);

            return $tenant;
        }

        if ($user->tenant_id === null) {
            abort(403, 'Your account is not linked to a tenant.');
        }

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $this->categories->assertMyCrmSyncTenant($tenant);

        return $tenant;
    }

    private function backToIndex(Request $request, Tenant $tenant): RedirectResponse
    {
        $params = [];

        /** @var User $user */
        $user = Auth::user();

        if ($user->isMaster()) {
            $params['tenant_id'] = $tenant->id;
        }

        return redirect()->route('admin.contact-categories.index', $params);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Tenant>
     */
    private function myCrmSyncTenants()
    {
        return Tenant::query()
            ->where('integration->slug', MyCrmSyncCrmUsersConnector::integrationSlug())
            ->orderBy('company_name');
    }

    /**
     * @return list<array{id: int, company_name: string}>
     */
    private function tenantOptions(): array
    {
        return $this->myCrmSyncTenants()
            ->get(['id', 'company_name'])
            ->map(fn (Tenant $tenant) => [
                'id' => (int) $tenant->id,
                'company_name' => (string) $tenant->company_name,
            ])
            ->values()
            ->all();
    }
}
