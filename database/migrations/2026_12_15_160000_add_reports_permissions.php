<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $guard = 'web';
        $names = [
            'reports.view',
            'nav.reports.show',
            'nav.reports.talk-time.show',
        ];

        $permissions = [];
        foreach ($names as $name) {
            $permissions[] = Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => $guard,
            ]);
        }

        $roles = Role::query()
            ->where('guard_name', $guard)
            ->where(function ($q) {
                $q->whereIn('slug', ['super_admin', 'tenant_admin', 'tenant_user'])
                    ->orWhereIn('name', ['Super Admin', 'Tenant Admin', 'Tenant User']);
            })
            ->get();

        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                if (! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = [
            'reports.view',
            'nav.reports.show',
            'nav.reports.talk-time.show',
        ];

        Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $names)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
