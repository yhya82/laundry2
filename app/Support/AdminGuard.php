<?php

namespace App\Support;

use App\Models\User;

/**
 * The system must always keep at least one ACTIVE Admin -- otherwise nobody
 * could manage users, change security settings or restore access. Every
 * action that could remove the last one (taking away the Admin role,
 * deactivating) asks here first.
 */
class AdminGuard
{
    public const LAST_ADMIN_MESSAGE = 'This is the last active Admin. Make someone else an Admin first.';

    /**
     * Would this change leave no active Admin?
     *
     * @param  bool  $staysAdmin  whether $user still has the Admin role afterwards
     * @param  bool  $staysActive  whether $user is still active afterwards
     */
    public static function wouldLeaveNoActiveAdmin(User $user, bool $staysAdmin, bool $staysActive): bool
    {
        // Only matters if they're an active Admin right now and won't be after.
        if (! $user->is_active || ! $user->hasRole('Admin') || ($staysAdmin && $staysActive)) {
            return false;
        }

        return ! User::role('Admin')
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();
    }
}
