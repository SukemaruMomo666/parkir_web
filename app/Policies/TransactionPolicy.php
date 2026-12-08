<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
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
        return $user->isVendor() || $user->isDriver();
    }

    public function view(User $user, Transaction $transaction): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($transaction->vendor_id)
                && (
                    $user->hasPermission('view_transactions', $transaction->vendor_id)
                    || $user->hasPermission('manage_transactions', $transaction->vendor_id)
                );
        }

        return $transaction->user_id !== null
            && (int) $transaction->user_id === (int) $user->id
            && $user->hasPermission('view_own_transactions');
    }

    public function reconcile(User $user, Transaction $transaction): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($transaction->vendor_id)
            && $user->hasPermission('manage_transactions', $transaction->vendor_id);
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return false;
    }
}
