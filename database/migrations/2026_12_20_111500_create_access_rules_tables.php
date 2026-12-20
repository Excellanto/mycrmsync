<?php

use App\Models\Role;
use App\Support\ApplicationCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_role_access_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('role_slug', 64);
            $table->string('rule_key', 128);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['tenant_id', 'role_slug', 'rule_key']);
        });

        Schema::create('user_access_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rule_key', 128);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['user_id', 'rule_key']);
        });

        $permission = Permission::firstOrCreate([
            'name' => 'nav.user-management.access-rules.show',
            'guard_name' => 'web',
        ]);

        Role::query()
            ->where('guard_name', 'web')
            ->where(function ($query) {
                $query->whereIn('slug', ['super_admin', 'tenant_admin'])
                    ->orWhereIn('name', ['Super Admin', 'Tenant Admin'])
                    ->orWhere('is_platform_scope', true);
            })
            ->get()
            ->each(function (Role $role) use ($permission): void {
                if (! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            });

        Permission::query()
            ->where('guard_name', 'web')
            ->where('name', 'nav.user-management.assignment-rules.show')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        ApplicationCache::bumpUserAuthVersion();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_access_rules');
        Schema::dropIfExists('tenant_role_access_rules');

        Permission::query()
            ->where('guard_name', 'web')
            ->where('name', 'nav.user-management.access-rules.show')
            ->delete();

        Permission::firstOrCreate([
            'name' => 'nav.user-management.assignment-rules.show',
            'guard_name' => 'web',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        ApplicationCache::bumpUserAuthVersion();
    }
};
