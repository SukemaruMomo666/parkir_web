<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

class NotificationPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->isVendor()
            || ($user->isDriver() && $user->hasPermission('view_own_notifications'));
    }

    public function view(User $user, Notification $notification): bool
    {
        if ($user->isVendor()) {
            if ($notification->vendor_id === null || ! $user->belongsToVendor((int) $notification->vendor_id)) {
                return false;
            }

            if ($notification->user_id !== null && (int) $notification->user_id !== (int) $user->id) {
                return false;
            }

            return $notification->portal_scope === 'vendor';
        }

        return (int) $notification->user_id === (int) $user->id
            && $notification->portal_scope === 'driver'
            && $user->hasPermission('view_own_notifications');
    }

    public function update(User $user, Notification $notification): bool
    {
        return $this->view($user, $notification);
    }

    public function delete(User $user, Notification $notification): bool
    {
        return $this->view($user, $notification);
    }
}
