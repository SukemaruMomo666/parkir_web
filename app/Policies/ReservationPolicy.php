<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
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
        return ($user->isVendor() && ($user->hasPermission('view_parking_sessions', $user->resolvedVendorId()) || $user->hasPermission('manage_parking_sessions', $user->resolvedVendorId())))
            || ($user->isDriver() && $user->hasPermission('create_reservations'));
    }

    public function view(User $user, Reservation $reservation): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($reservation->vendor_id)
                && (
                    $user->hasPermission('view_parking_sessions', $reservation->vendor_id)
                    || $user->hasPermission('manage_parking_sessions', $reservation->vendor_id)
                );
        }

        return (int) $reservation->user_id === (int) $user->id
            && ($user->hasPermission('create_reservations') || $user->hasPermission('view_own_sessions'));
    }

    public function create(User $user): bool
    {
        return ($user->isDriver() && $user->hasPermission('create_reservations'))
            || ($user->isVendor() && $user->hasPermission('manage_parking_sessions', $user->resolvedVendorId()));
    }

    public function update(User $user, Reservation $reservation): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($reservation->vendor_id)
                && $user->hasPermission('manage_parking_sessions', $reservation->vendor_id);
        }

        return (int) $reservation->user_id === (int) $user->id
            && $user->hasPermission('create_reservations');
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $this->update($user, $reservation);
    }

    public function checkIn(User $user, Reservation $reservation): bool
    {
        if (! $user->isVendor()) {
            return false;
        }

        return $user->belongsToVendor($reservation->vendor_id)
            && (
                $user->hasPermission('manage_parking_sessions', $reservation->vendor_id)
                || $user->hasPermission('open_gate', $reservation->vendor_id)
            );
    }

    public function viewTicket(User $user, Reservation $reservation): bool
    {
        return $this->view($user, $reservation);
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return $this->update($user, $reservation);
    }
}
