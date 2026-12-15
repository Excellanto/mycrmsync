<?php

namespace App\Services\Contacts;

use App\Integrations\Connectors\MyCrmSync\MyCrmSyncCrmUsersConnector;
use App\Models\ContactCategory;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

final class ContactCategoryService
{
    public function assertMyCrmSyncTenant(Tenant $tenant): void
    {
        $slug = (string) data_get($tenant->integration, 'slug', '');

        if ($slug !== MyCrmSyncCrmUsersConnector::integrationSlug()) {
            throw ValidationException::withMessages([
                'tenant_id' => ['Contact categories are available for SalesCaller companies.'],
            ]);
        }
    }

    /**
     * @return list<array{id: int, name: string, contacts: int}>
     */
    public function list(Tenant $tenant): array
    {
        $this->assertMyCrmSyncTenant($tenant);

        return ContactCategory::query()
            ->where('tenant_id', $tenant->id)
            ->withCount('contacts')
            ->orderBy('name')
            ->get()
            ->map(fn (ContactCategory $category) => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'contacts' => (int) $category->contacts_count,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function optionsForTenant(int $tenantId): array
    {
        return ContactCategory::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ContactCategory $category) => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
            ])
            ->values()
            ->all();
    }

    public function create(Tenant $tenant, string $name): ContactCategory
    {
        $this->assertMyCrmSyncTenant($tenant);
        $name = $this->normalizeName($name);
        $this->assertUnique($tenant, $name);

        return ContactCategory::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
        ]);
    }

    public function update(Tenant $tenant, int $id, string $name): ContactCategory
    {
        $this->assertMyCrmSyncTenant($tenant);
        $category = $this->findForTenant($tenant, $id);
        $name = $this->normalizeName($name);
        $this->assertUnique($tenant, $name, $category->id);
        $category->update(['name' => $name]);

        return $category->fresh();
    }

    public function delete(Tenant $tenant, int $id): void
    {
        $this->assertMyCrmSyncTenant($tenant);
        $this->findForTenant($tenant, $id)->delete();
    }

    private function findForTenant(Tenant $tenant, int $id): ContactCategory
    {
        $category = ContactCategory::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($id)
            ->first();

        if ($category === null) {
            throw ValidationException::withMessages([
                'id' => ['That category was not found.'],
            ]);
        }

        return $category;
    }

    private function normalizeName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Enter a category name.'],
            ]);
        }

        if (mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => ['Category names can be at most 100 characters.'],
            ]);
        }

        return $name;
    }

    private function assertUnique(Tenant $tenant, string $name, ?int $ignoreId = null): void
    {
        $exists = ContactCategory::query()
            ->where('tenant_id', $tenant->id)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['That category already exists.'],
            ]);
        }
    }
}
