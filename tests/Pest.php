<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest
|--------------------------------------------------------------------------
| The class-based tests (tests/Feature, tests/Unit) run as they are.
| tests/Feature/Regression holds the regression guards from the 2026-11-25
| security audit: each test states the CORRECT behaviour for a problem that
| was found and fixed, so a failure means it has come back. They run with
| every `php artisan test`.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(PermissionsAndRolesSeeder::class))
    ->in('Feature/Regression');

function userWithRole(string $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->syncRoles([$role]);

    return $user;
}

function admin(array $attributes = []): User
{
    return userWithRole('Admin', $attributes);
}

function laundryStaff(array $attributes = []): User
{
    return userWithRole('Laundry', $attributes);
}

/** A non-Admin who holds users.manage (e.g. a shop manager). */
function manager(): User
{
    $role = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
    $role->syncPermissions(['users.manage', 'customers.view', 'orders.view']);

    return userWithRole('Manager');
}

function walkInOrder(float $subtotal = 200, ?Customer $customer = null, array $attributes = []): Order
{
    return Order::create(array_merge([
        'order_number' => Numbering::nextOrderNumber(),
        'customer_id' => ($customer ?? Customer::factory()->create())->id,
        'order_source' => 'walk_in',
        'subtotal' => $subtotal,
    ], $attributes))->fresh();
}
