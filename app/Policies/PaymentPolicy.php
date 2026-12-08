<?php

namespace App\Policies;

use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;

class PaymentPolicy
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
        if ($user->isVendor()) {
            $vendorId = $user->resolvedVendorId();

            return $user->hasPermission('view_transactions', $vendorId)
                || $user->hasPermission('manage_transactions', $vendorId)
                || $user->hasPermission('view_revenue', $vendorId);
        }

        return $user->hasPermission('view_own_transactions') || $user->hasPermission('make_payments');
    }

    public function create(User $user, ParkingSession|Reservation $payable): bool
    {
        $vendorId = (int) $payable->vendor_id;

        if ($user->isVendor()) {
            return $user->belongsToVendor($vendorId)
                && (
                    $user->hasPermission('manage_transactions', $vendorId)
                    || $user->hasPermission('manage_parking_sessions', $vendorId)
                );
        }

        return $payable->user_id !== null
            && (int) $payable->user_id === (int) $user->id
            && $user->hasPermission('make_payments');
    }

    public function view(User $user, Payment $payment): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($payment->vendor_id)
                && (
                    $user->hasPermission('view_transactions', $payment->vendor_id)
                    || $user->hasPermission('manage_transactions', $payment->vendor_id)
                );
        }

        $ownerId = $payment->transaction?->user_id
            ?? $payment->parkingSession?->user_id
            ?? $payment->reservation?->user_id;

        return $ownerId !== null
            && (int) $ownerId === (int) $user->id
            && ($user->hasPermission('view_own_transactions') || $user->hasPermission('make_payments'));
    }
}
