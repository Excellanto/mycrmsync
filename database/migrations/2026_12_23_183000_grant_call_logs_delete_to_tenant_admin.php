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
        $permission = Permission::firstOrCreate([
            'name' => 'call-logs.delete',
            'guard_name' => $guard,
        ]);

        $roles = Role::query()
            ->where('guard_name', $guard)
            ->where(function ($query) {
                $query->whereIn('slug', ['super_admin', 'tenant_admin'])
                    ->orWhereIn('name', ['Super Admin', 'Tenant Admin']);
            })
            ->get();

        foreach ($roles as $role) {
            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::query()
            ->where('name', 'call-logs.delete')
            ->where('guard_name', 'web')
            ->first();

        if ($permission === null) {
            return;
        }

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->where(function ($query) {
                $query->where('slug', 'tenant_admin')
                    ->orWhere('name', 'Tenant Admin');
            })
            ->get();

        foreach ($roles as $role) {
            $role->revokePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
