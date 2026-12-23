<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'phone_2',
        'company_name',
        'business_info',
        'source',
        'type',
        'contact_category_id',
        'assigned_to',
        'created_by',
        'view_only',
        'city',
        'state',
        'postal_code',
        'address',
        'country',
        'website',
        'timezone',
        'profile_photo',
        'date_of_birth',
        'tags',
    ];

    protected $casts = [
        'tags' => 'array',
        'date_of_birth' => 'date',
        'view_only' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The creator and the current assignee may edit or delete this contact.
     */
    public function isCreatedOrAssignedTo(User $user): bool
    {
        $userId = (int) $user->id;

        if ($this->created_by !== null && (int) $this->created_by === $userId) {
            return true;
        }

        return $this->assigned_to !== null && (int) $this->assigned_to === $userId;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ContactCategory::class, 'contact_category_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ContactNote::class)->orderByDesc('created_at');
    }

    public function scopeForTenantId(Builder $query, int $tenantId): Builder
    {
        return $query->where($query->qualifyColumn('tenant_id'), $tenantId);
    }

    /**
     * Contacts marked view-only appear only for the user they are assigned to.
     */
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->where(function (Builder $visible) use ($viewer): void {
            $visible->where($visible->qualifyColumn('view_only'), false)
                ->orWhere($visible->qualifyColumn('assigned_to'), $viewer->id);
        });
    }
}
