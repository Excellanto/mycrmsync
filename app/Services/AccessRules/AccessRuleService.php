<?php

namespace App\Services\AccessRules;

use App\Models\Tenant;
use App\Models\TenantRoleAccessRule;
use App\Models\User;
use App\Models\UserAccessRule;
use App\Support\AccessRuleCatalog;
use App\Support\ApplicationCache;
use Illuminate\Support\Collection;

final class AccessRuleService
{
    public function allows(User $user, string $key): bool
    {
        $rule = AccessRuleCatalog::find($key);
        if ($rule === null) {
            return false;
        }

        if ($user->isMaster()) {
            return empty($rule['inverted']);
        }

        if ($rule['locked']) {
            return AccessRuleCatalog::defaultForRole($key, $this->roleSlugFor($user));
        }

        $userOverride = UserAccessRule::query()
            ->where('user_id', $user->id)
            ->where('rule_key', $key)
            ->first();

        if ($userOverride !== null) {
            return (bool) $userOverride->enabled;
        }

        $roleSlug = $this->roleSlugFor($user);
        if ($user->tenant_id !== null) {
            $tenantOverride = TenantRoleAccessRule::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('role_slug', $roleSlug)
                ->where('rule_key', $key)
                ->first();

            if ($tenantOverride !== null) {
                return (bool) $tenantOverride->enabled;
            }
        }

        return AccessRuleCatalog::defaultForRole($key, $roleSlug);
    }

    /**
     * @return array<string, bool>
     */
    public function resolvedMap(User $user): array
    {
        $map = [];
        foreach (AccessRuleCatalog::all() as $rule) {
            $map[$rule['key']] = $this->allows($user, $rule['key']);
        }

        return $map;
    }

    public function roleSlugFor(User $user): string
    {
        if ($user->isMaster()) {
            return 'super_admin';
        }

        $user->loadMissing('roles');
        $slugs = $user->roles->pluck('slug')->filter()->values();

        if ($slugs->contains(AccessRuleCatalog::ROLE_TENANT_ADMIN)) {
            return AccessRuleCatalog::ROLE_TENANT_ADMIN;
        }

        if ($slugs->contains(AccessRuleCatalog::ROLE_TENANT_USER)) {
            return AccessRuleCatalog::ROLE_TENANT_USER;
        }

        return AccessRuleCatalog::ROLE_TENANT_USER;
    }

    public function canManage(User $actor): bool
    {
        if ($actor->isMaster()) {
            return true;
        }

        return $actor->tenant_id !== null
            && $this->roleSlugFor($actor) === AccessRuleCatalog::ROLE_TENANT_ADMIN;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tenantRoleRows(Tenant $tenant, string $roleSlug): array
    {
        $overrides = TenantRoleAccessRule::query()
            ->where('tenant_id', $tenant->id)
            ->where('role_slug', $roleSlug)
            ->get()
            ->keyBy('rule_key');

        $rows = [];
        foreach (AccessRuleCatalog::all() as $rule) {
            $default = AccessRuleCatalog::defaultForRole($rule['key'], $roleSlug);
            $override = $overrides->get($rule['key']);
            $enabled = $rule['locked']
                ? $default
                : ($override !== null ? (bool) $override->enabled : $default);

            $rows[] = [
                ...$rule,
                'default' => $default,
                'enabled' => $enabled,
                'overridden' => ! $rule['locked'] && $override !== null,
                'source' => $rule['locked'] ? 'locked' : ($override !== null ? 'tenant' : 'default'),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function userRows(User $user): array
    {
        $overrides = UserAccessRule::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('rule_key');

        $roleSlug = $this->roleSlugFor($user);
        $rows = [];

        foreach (AccessRuleCatalog::all() as $rule) {
            $inherited = $this->inheritedForUser($user, $rule['key'], $roleSlug);
            $override = $overrides->get($rule['key']);
            $enabled = $rule['locked'] || ! $rule['user_overridable']
                ? $inherited
                : ($override !== null ? (bool) $override->enabled : $inherited);

            $rows[] = [
                ...$rule,
                'inherited' => $inherited,
                'enabled' => $enabled,
                'overridden' => $rule['user_overridable'] && $override !== null,
                'override' => $override !== null ? (bool) $override->enabled : null,
                'source' => $rule['locked']
                    ? 'locked'
                    : ($override !== null ? 'user' : 'inherited'),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, bool>  $values
     */
    public function saveTenantRole(Tenant $tenant, string $roleSlug, array $values): void
    {
        $allowedRoles = [AccessRuleCatalog::ROLE_TENANT_ADMIN, AccessRuleCatalog::ROLE_TENANT_USER];
        if (! in_array($roleSlug, $allowedRoles, true)) {
            abort(422, 'Unknown role.');
        }

        foreach (AccessRuleCatalog::toggleableKeys() as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $enabled = (bool) $values[$key];
            $default = AccessRuleCatalog::defaultForRole($key, $roleSlug);

            if ($enabled === $default) {
                TenantRoleAccessRule::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('role_slug', $roleSlug)
                    ->where('rule_key', $key)
                    ->delete();

                continue;
            }

            TenantRoleAccessRule::query()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'role_slug' => $roleSlug,
                    'rule_key' => $key,
                ],
                ['enabled' => $enabled],
            );
        }

        ApplicationCache::forgetAuthForTenantUsers((int) $tenant->id);
        ApplicationCache::bumpUserAuthVersion();
    }

    /**
     * @param  array<string, bool|null>  $values  null clears the user override
     */
    public function saveUser(User $user, array $values): void
    {
        foreach (AccessRuleCatalog::all() as $rule) {
            if (! $rule['user_overridable'] || $rule['locked']) {
                continue;
            }

            $key = $rule['key'];
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key];
            if ($value === null) {
                UserAccessRule::query()
                    ->where('user_id', $user->id)
                    ->where('rule_key', $key)
                    ->delete();

                continue;
            }

            UserAccessRule::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'rule_key' => $key,
                ],
                ['enabled' => (bool) $value],
            );
        }

        ApplicationCache::forgetUserAuth((int) $user->id);
        ApplicationCache::bumpUserAuthVersion();
    }

    /**
     * @return Collection<int, User>
     */
    public function usersForTenant(int $tenantId): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->with('roles:id,name,slug')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'tenant_id']);
    }

    private function inheritedForUser(User $user, string $key, string $roleSlug): bool
    {
        $rule = AccessRuleCatalog::find($key);
        if ($rule === null) {
            return false;
        }

        if ($user->isMaster()) {
            return empty($rule['inverted']);
        }

        if ($rule['locked']) {
            return AccessRuleCatalog::defaultForRole($key, $roleSlug);
        }

        if ($user->tenant_id !== null) {
            $tenantOverride = TenantRoleAccessRule::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('role_slug', $roleSlug)
                ->where('rule_key', $key)
                ->first();

            if ($tenantOverride !== null) {
                return (bool) $tenantOverride->enabled;
            }
        }

        return AccessRuleCatalog::defaultForRole($key, $roleSlug);
    }
}
