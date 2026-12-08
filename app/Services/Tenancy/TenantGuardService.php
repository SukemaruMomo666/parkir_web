<?php

namespace App\Services\Tenancy;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class TenantGuardService
{
    /**
     * Resolve and authorize the active vendor ID for a user without trusting arbitrary frontend input.
     *
     * @throws AuthorizationException
     */
    public function resolveAuthorizedVendorId(User $user, ?int $requestedVendorId = null): ?int
    {
        if ($user->isSuperAdmin()) {
            return $requestedVendorId;
        }

        if ($user->isVendor()) {
            if ($requestedVendorId !== null) {
                $this->assertUserCanAccessVendor($user, $requestedVendorId);

                return $requestedVendorId;
            }

            $resolved = $user->resolvedVendorId();
            if ($resolved === null) {
                throw new AuthorizationException('No authorized vendor tenant is linked to this account.');
            }

            return $resolved;
        }

        if ($requestedVendorId !== null) {
            throw new AuthorizationException('Drivers cannot assume a vendor tenant context.');
        }

        return null;
    }

    /**
     * Assert that the given user is authorized to act within the given vendor.
     *
     * @throws AuthorizationException
     */
    public function assertUserCanAccessVendor(User $user, int|Vendor $vendor): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if (! $user->belongsToVendor($vendor)) {
            throw new AuthorizationException('Forbidden: You do not have access to this vendor tenant.');
        }
    }

    /**
     * Assert that a model resource belongs to the given vendor.
     *
     * @throws AuthorizationException
     */
    public function assertResourceBelongsToVendor(Model $resource, int|Vendor $vendor): void
    {
        $vendorId = $vendor instanceof Vendor ? $vendor->id : $vendor;
        $resourceVendorId = (int) $resource->getAttribute('vendor_id');

        if ($resourceVendorId !== (int) $vendorId) {
            throw new AuthorizationException('Forbidden: Resource belongs to a different vendor tenant.');
        }
    }
}
