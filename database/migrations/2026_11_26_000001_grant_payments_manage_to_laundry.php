<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * payments.manage is now actually enforced on every place money is taken
 * (it existed before but nothing checked it). The Laundry role takes
 * payments at the till, so it gets the permission -- ADDED only, so any
 * other permissions an Admin has ticked for Laundry are left exactly as
 * they are (re-running the seeder would sync and wipe those).
 *
 * Data only (no table changes).
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'payments.manage', 'guard_name' => 'web'],
            ['module' => 'payments']
        );

        Role::where('name', 'Laundry')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        // Admin already has every permission via the seeder; make sure.
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'Laundry')->where('guard_name', 'web')->first()?->revokePermissionTo('payments.manage');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
