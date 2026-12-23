<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'tenant_id',
        'intsysuser',
        'call_log_sync_token_hash',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'call_log_sync_token_hash',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Platform-wide (cross-tenant) access — driven by {@see \App\Models\Role::$is_platform_scope} in the DB.
     */
    public function isMaster(): bool
    {
        if ($this->roles()->where('is_platform_scope', true)->exists()) {
            return true;
        }

        return $this->roles()->where('slug', 'super_admin')->exists();
    }

    public function isTenantAdmin(): bool
    {
        if ($this->isMaster() || $this->tenant_id === null) {
            return false;
        }

        return $this->roles()->where('slug', 'tenant_admin')->exists();
    }

    public function allowsRule(string $key): bool
    {
        return app(\App\Services\AccessRules\AccessRuleService::class)->allows($this, $key);
    }

    /**
     * The users table lists only this account.
     */
    public function listsOnlyOwnUser(): bool
    {
        if ($this->isMaster()) {
            return false;
        }

        return ! $this->allowsRule('users.view_company_users');
    }

    /**
     * Contact CSV/Excel import follows the contacts.import access rule.
     */
    public function canImportContacts(): bool
    {
        return $this->allowsRule('contacts.import');
    }

    /**
     * Contact deletion is blocked when Hide Delete Option is on.
     */
    public function canDeleteContacts(): bool
    {
        return $this->can('contacts.delete') && ! $this->allowsRule('contacts.hide_delete');
    }

    /**
     * Call log deletion is blocked when Hide Delete Option is on.
     */
    public function canDeleteCallLogs(): bool
    {
        return $this->can('call-logs.delete') && ! $this->allowsRule('call-logs.hide_delete');
    }

    /**
     * Super Admin and Tenant Admin may delete multiple call logs at once.
     */
    public function canBulkDeleteCallLogs(): bool
    {
        return ($this->isMaster() || $this->isTenantAdmin()) && $this->canDeleteCallLogs();
    }
}
