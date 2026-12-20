<?php

namespace App\Support;

/**
 * Named access rules that sit above the Roles permission matrix.
 * Add a future rule here, seed defaults, then call User::allowsRule().
 */
final class AccessRuleCatalog
{
    public const ROLE_TENANT_ADMIN = 'tenant_admin';

    public const ROLE_TENANT_USER = 'tenant_user';

    /**
     * @return list<array{
     *     key: string,
     *     title: string,
     *     description: string,
     *     group: string,
     *     locked: bool,
     *     tenant_editable: bool,
     *     user_overridable: bool,
     *     inverted?: bool,
     *     defaults: array{tenant_admin: bool, tenant_user: bool}
     * }>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'scope.tenant_isolation',
                'title' => 'Stay inside own company',
                'description' => 'Tenant accounts only see and manage their own company data.',
                'group' => 'Locked platform rules',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => true],
            ],
            [
                'key' => 'roles.cannot_assign_super_admin',
                'title' => 'Cannot assign Super Admin',
                'description' => 'Tenant accounts cannot see or assign Super Admin or other platform-wide roles.',
                'group' => 'Locked platform rules',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => true],
            ],
            [
                'key' => 'tenants.active_login_only',
                'title' => 'Only Active companies can log in',
                'description' => 'Users of new, inactive, or suspended companies cannot sign in.',
                'group' => 'Locked platform rules',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => true],
            ],
            [
                'key' => 'users.view_company_users',
                'title' => 'See other users in the company',
                'description' => 'Show every user in the company on the Users table. Off means the account sees only itself.',
                'group' => 'Users',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'users.assign_roles',
                'title' => 'Assign or change roles',
                'description' => 'Show the Role dropdown and allow role or extra-permission changes.',
                'group' => 'Users',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'users.impersonate',
                'title' => 'Log in as another user',
                'description' => 'Allow the Log in as user action for accounts in the same company.',
                'group' => 'Users',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'contacts.import',
                'title' => 'Download sample and import contacts',
                'description' => 'Show Download sample file and Import CSV / Excel on Contacts.',
                'group' => 'Contacts',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'contacts.hide_delete',
                'title' => 'Hide Delete Option for Users',
                'description' => 'Hide the Delete contact button and block contact deletion.',
                'group' => 'Contacts',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'inverted' => true,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => true],
            ],
            [
                'key' => 'call-logs.hide_delete',
                'title' => 'Hide Delete Option for Call Logs',
                'description' => 'Hide the Delete call log button and block call log deletion.',
                'group' => 'Call logs',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'inverted' => true,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => true],
            ],
            [
                'key' => 'tenants.manage_own_company',
                'title' => 'Manage own company',
                'description' => 'Open the Company page for profile, logo, and CRM integration.',
                'group' => 'Company',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'tasks.delete_others',
                'title' => 'Delete other users’ tasks',
                'description' => 'Delete any task in the company, not only tasks the user created or owns.',
                'group' => 'Tasks and notes',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'notes.manage_all',
                'title' => 'Manage all contact notes',
                'description' => 'Edit or delete any contact note in the company, not only notes the user wrote.',
                'group' => 'Tasks and notes',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'reminders.manage_tenant',
                'title' => 'Manage company reminders',
                'description' => 'Complete, snooze, or dismiss reminders that belong to other users in the company.',
                'group' => 'Tasks and notes',
                'locked' => false,
                'tenant_editable' => true,
                'user_overridable' => true,
                'defaults' => ['tenant_admin' => true, 'tenant_user' => false],
            ],
            [
                'key' => 'tenants.list_all',
                'title' => 'List every company',
                'description' => 'See the platform Tenants directory. Super Admin only.',
                'group' => 'Super Admin only',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => false],
            ],
            [
                'key' => 'tenants.change_status',
                'title' => 'Change company status',
                'description' => 'Set a company to new, active, inactive, or suspended. Super Admin only.',
                'group' => 'Super Admin only',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => false],
            ],
            [
                'key' => 'users.view_all_companies',
                'title' => 'See users from every company',
                'description' => 'List users across tenants, with company filter and System column. Super Admin only.',
                'group' => 'Super Admin only',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => false],
            ],
            [
                'key' => 'dashboard.platform',
                'title' => 'Platform dashboard',
                'description' => 'See cross-company tenant, user, call, and recording stats. Super Admin only.',
                'group' => 'Super Admin only',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => false],
            ],
            [
                'key' => 'activity_logs.delete',
                'title' => 'Delete activity logs',
                'description' => 'Delete activity log rows. Super Admin only.',
                'group' => 'Super Admin only',
                'locked' => true,
                'tenant_editable' => false,
                'user_overridable' => false,
                'defaults' => ['tenant_admin' => false, 'tenant_user' => false],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function keyed(): array
    {
        $keyed = [];
        foreach (self::all() as $rule) {
            $keyed[$rule['key']] = $rule;
        }

        return $keyed;
    }

    public static function find(string $key): ?array
    {
        return self::keyed()[$key] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function toggleableKeys(): array
    {
        return array_values(array_map(
            fn (array $rule) => $rule['key'],
            array_filter(self::all(), fn (array $rule) => $rule['locked'] === false),
        ));
    }

    public static function defaultForRole(string $key, string $roleSlug): bool
    {
        $rule = self::find($key);
        if ($rule === null) {
            return false;
        }

        if ($roleSlug === self::ROLE_TENANT_ADMIN) {
            return (bool) $rule['defaults']['tenant_admin'];
        }

        return (bool) $rule['defaults']['tenant_user'];
    }
}
