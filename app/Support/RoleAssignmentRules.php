<?php

namespace App\Support;

use App\Models\User;

/**
 * Human-readable bullets for the user create/edit form.
 *
 * How to extend assignment rules:
 * 1. UI list: adjust {@see \App\Models\Role::scopeAssignableByUser} so non-masters only see assignable roles.
 * 2. Server enforcement: extend {@see \App\Http\Controllers\UserController::validatedAssignableRoles} so the API
 *    rejects anything a tenant must not assign (never rely on the UI alone).
 * 3. Copy: add matching lines here — short hints in {@see self::descriptionsFor}.
 */
final class RoleAssignmentRules
{
    /**
     * @return list<string>
     */
    public static function descriptionsFor(User $actor): array
    {
        if ($actor->isMaster()) {
            return [
                'You may assign any role, including platform-wide roles (for example Super Admin).',
                'Assign roles carefully: platform roles grant access across all tenants.',
            ];
        }

        return [
            'You may only assign tenant-scoped roles (for example Tenant Admin or Tenant User).',
            'Super Admin and other platform-wide roles cannot be assigned from a tenant account.',
        ];
    }
}
