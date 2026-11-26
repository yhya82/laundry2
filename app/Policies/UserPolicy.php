<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may act on a staff account. users.manage (checked by the route) lets
 * someone manage staff in general; this adds the one rule that matters most:
 * ONLY AN ADMIN CAN TOUCH AN ADMIN. Without it, a non-Admin manager could
 * change an Admin's email to their own and take the account over through
 * "Forgot password", or demote / deactivate every Admin.
 *
 * Laravel finds this automatically (App\Policies\UserPolicy for App\Models\User).
 */
class UserPolicy
{
    /** Edit details, change roles, deactivate/activate, reset the password. */
    public function manage(User $actor, User $target): bool
    {
        return ! $target->hasRole('Admin') || $actor->hasRole('Admin');
    }
}
