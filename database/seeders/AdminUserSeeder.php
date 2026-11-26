<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\SecurityPolicy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('laundry.seed_admin.email');
        $password = config('laundry.seed_admin.password');

        $isDev = app()->environment(['local', 'testing']);

        if (! $password) {
            if ($isDev) {
                $password = 'password';
            } else {
                throw new \RuntimeException(
                    'ADMIN_SEED_PASSWORD must be set before seeding outside local/testing — refusing to create an admin account with a guessable default password.'
                );
            }
        } elseif (! SecurityPolicy::meetsCurrentPolicy($password)) {
            // A password someone chose must meet the same policy as every
            // other password in the app.
            throw new \RuntimeException(
                'ADMIN_SEED_PASSWORD does not meet the password policy ('.implode(', ', SecurityPolicy::passwordRequirements()).').'
            );
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'System Admin',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                // users.phone is required (and unique). Set ADMIN_SEED_PHONE
                // to the admin's real number; the default is a placeholder in
                // the valid format, to be changed on the admin's profile.
                'phone' => PhoneNumber::normalize(config('laundry.seed_admin.phone')),
            ]
        );

        // Temporary, like every password someone else set: the admin chooses
        // their own at first sign-in (EnforcePasswordPolicy).
        $user->forceFill(['must_change_password' => true])->saveQuietly();

        if (! Role::where('name', 'Admin')->where('guard_name', 'web')->exists()) {
            $this->command?->warn('Admin role not found — run PermissionsAndRolesSeeder first.');

            return;
        }

        $user->syncRoles(['Admin']);

        // Never print a real password into deploy logs.
        $this->command?->info($isDev
            ? "Seeded admin user: {$email} / {$password} (you'll be asked to change it at first sign-in)"
            : "Seeded admin user: {$email} (password from ADMIN_SEED_PASSWORD; must be changed at first sign-in)");
    }
}
