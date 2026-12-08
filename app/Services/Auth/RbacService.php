<?php

namespace App\Services\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Support\Auth\RoleRegistry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RbacService
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    public function assignRole(User $target, string $roleSlug, ?int $vendorId = null, ?User $actor = null): void
    {
        $canonical = RoleRegistry::normalizeRoleSlug($roleSlug) ?? $roleSlug;
        $role = Role::where('slug', $canonical)->first();

        if (! $role) {
            throw new InvalidArgumentException("Role [{$roleSlug}] does not exist.");
        }

        DB::table('role_user')->updateOrInsert(
            [
                'user_id' => $target->id,
                'role_id' => $role->id,
                'vendor_id' => $vendorId,
            ],
            [
                'assigned_by' => $actor?->id,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->auditLogger->record(
            action: 'rbac.role_assigned',
            auditable: $target,
            newValues: [
                'role_slug' => $canonical,
                'vendor_id' => $vendorId,
            ],
            actor: $actor,
            vendorId: $vendorId
        );
    }

    public function revokeRole(User $target, string $roleSlug, ?int $vendorId = null, ?User $actor = null): void
    {
        $canonical = RoleRegistry::normalizeRoleSlug($roleSlug) ?? $roleSlug;
        $role = Role::where('slug', $canonical)->first();

        if (! $role) {
            return;
        }

        DB::table('role_user')
            ->where('user_id', $target->id)
            ->where('role_id', $role->id)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->delete();

        $this->auditLogger->record(
            action: 'rbac.role_revoked',
            auditable: $target,
            oldValues: [
                'role_slug' => $canonical,
                'vendor_id' => $vendorId,
            ],
            actor: $actor,
            vendorId: $vendorId
        );
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    public function syncRolePermissions(Role $role, array $permissionSlugs, ?User $actor = null): void
    {
        $old = $role->permissions()->pluck('slug')->all();
        $permIds = Permission::whereIn('slug', $permissionSlugs)->pluck('id')->all();
        $role->permissions()->sync($permIds);

        $this->auditLogger->record(
            action: 'rbac.permissions_updated',
            auditable: $role,
            oldValues: ['permissions' => $old],
            newValues: ['permissions' => $permissionSlugs],
            actor: $actor
        );
    }

    /**
     * @param  list<int>  $assignedLocationIds
     */
    public function assignVendorStaff(
        Vendor $vendor,
        User $staffUser,
        string $roleSlug,
        ?User $actor = null,
        array $assignedLocationIds = []
    ): void {
        $canonical = RoleRegistry::normalizeRoleSlug($roleSlug) ?? $roleSlug;
        $role = Role::where('slug', $canonical)->first();

        if (! $role || ! RoleRegistry::isVendorRole($canonical)) {
            throw new InvalidArgumentException("Invalid vendor staff role [{$roleSlug}].");
        }

        DB::transaction(function () use ($vendor, $staffUser, $role, $canonical, $actor, $assignedLocationIds): void {
            $staffUser->vendors()->syncWithoutDetaching([
                $vendor->id => [
                    'role_id' => $role->id,
                    'role_slug' => $canonical,
                    'is_primary' => $staffUser->primary_vendor_id === null || $staffUser->primary_vendor_id === $vendor->id,
                    'status' => 'active',
                    'assigned_location_ids' => empty($assignedLocationIds) ? null : json_encode($assignedLocationIds),
                    'joined_at' => now(),
                ],
            ]);

            if ($staffUser->primary_vendor_id === null) {
                $staffUser->forceFill(['primary_vendor_id' => $vendor->id])->save();
            }

            $this->assignRole($staffUser, $canonical, $vendor->id, $actor);

            $this->auditLogger->record(
                action: 'vendor.staff_added',
                auditable: $staffUser,
                newValues: [
                    'vendor_id' => $vendor->id,
                    'role_slug' => $canonical,
                    'assigned_location_ids' => $assignedLocationIds,
                ],
                actor: $actor,
                vendorId: $vendor->id
            );
        });
    }
}
