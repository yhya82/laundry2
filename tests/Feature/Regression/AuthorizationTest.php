<?php

/*
| AUTHORIZATION -- who can reach what. Each test states the CORRECT
| behaviour; a failure means a fixed problem has come back.
*/

use App\Models\Customer;
use App\Models\DamageType;
use App\Models\Notification;
use App\Models\Setting;
use App\Models\User;
use Spatie\Permission\Models\Role;

dataset('laundry-forbidden-pages', [
    'reports' => '/reports',
    'expenses' => '/expenses',
    'settings' => '/settings',
    'users' => '/users',
    'audit log' => '/audit',
    'audit export' => '/audit/export',
    'payments' => '/payments',
    'revenue export' => '/reports/export/revenue',
    'new customer form' => '/customers/create',
    'new subscription form' => '/subscriptions/create',
]);

it('keeps Laundry staff out of management pages', function (string $url) {
    $this->actingAs(laundryStaff())->get($url)->assertForbidden();
})->with('laundry-forbidden-pages');

it('keeps guests out of every app page', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with([
    '/dashboard', '/customers', '/orders', '/orders/create', '/collections', '/subscriptions', '/catalog/categories',
]);

it('keeps Laundry staff from changing prices, expenses, roles or settings', function (string $method, string $url) {
    $this->actingAs(laundryStaff())->{$method}($url, [])->assertForbidden();
})->with([
    'add laundry package' => ['post', '/catalog/packages/laundry'],
    'add expense' => ['post', '/expenses'],
    'add role' => ['post', '/roles'],
    'save settings' => ['put', '/settings'],
    'add user' => ['post', '/users'],
    'add expense category' => ['post', '/expenses/categories'],
    'add subscription' => ['post', '/subscriptions'],
]);

// ---- A non-Admin who holds users.manage must not be able to take over or
// ---- lock out Admins.

it('stops a non-Admin user manager from changing an Admin\'s email (account takeover via reset link)', function () {
    $boss = admin(['email' => 'boss@example.com']);

    $this->actingAs(manager())->put(route('users.update', $boss), [
        'name' => $boss->name, 'email' => 'attacker@example.com', 'phone' => '835190199',
    ]);

    expect($boss->fresh()->email)->toBe('boss@example.com');
});

it('stops a non-Admin user manager from removing the Admin role from an Admin', function () {
    $boss = admin();

    $this->actingAs(manager())->put(route('users.roles.update', $boss), ['roles' => ['Laundry']]);

    expect($boss->fresh()->hasRole('Admin'))->toBeTrue();
});

it('stops a non-Admin user manager from deactivating an Admin', function () {
    $boss = admin();

    $this->actingAs(manager())->post(route('users.toggleActive', $boss));

    expect($boss->fresh()->is_active)->toBeTrue();
});

it('stops a non-Admin user manager from editing the Admin role\'s permissions', function () {
    $adminRole = Role::findByName('Admin');
    $before = $adminRole->permissions->pluck('name')->sort()->values()->all();

    $this->actingAs(manager())->put(route('roles.permissions.update', $adminRole), ['permissions' => ['users.manage']]);

    expect($adminRole->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe($before);
});

it('stops a non-Admin user manager from granting their own role settings or audit access', function () {
    $me = manager();
    $myRole = Role::findByName('Manager');

    $this->actingAs($me)->put(route('roles.permissions.update', $myRole), [
        'permissions' => ['users.manage', 'settings.manage', 'audit.view', 'reports.view', 'expenses.manage'],
    ]);

    expect($me->fresh()->can('settings.manage'))->toBeFalse('a manager gave themselves settings.manage');
});

it('never leaves the system without an active Admin', function () {
    $onlyAdmin = admin();

    $this->actingAs($onlyAdmin)->put(route('users.roles.update', $onlyAdmin), ['roles' => ['Laundry']]);

    expect(User::role('Admin')->where('is_active', true)->count())->toBeGreaterThan(0);
});

// ---- Order assignment scoping ("only my orders" when assignment is on).

it('applies order assignment scoping to the receipt page', function () {
    Setting::set('order.assignment_enabled', 'true', 'order', 'boolean');
    $other = laundryStaff();
    $order = walkInOrder(attributes: ['assigned_to' => $other->id]);

    $this->actingAs(laundryStaff())->get(route('orders.receipt', $order))->assertForbidden();
});

it('applies order assignment scoping to damage reports', function () {
    Setting::set('order.assignment_enabled', 'true', 'order', 'boolean');
    $other = laundryStaff();
    $order = walkInOrder(attributes: ['assigned_to' => $other->id]);
    $type = DamageType::factory()->create();

    $this->actingAs(laundryStaff())->post(route('damage.store', $order), [
        'damage_type_id' => $type->id, 'item_description' => 'Shirt',
    ])->assertForbidden();
});

it('refuses to assign an order to a deactivated staff member', function () {
    $gone = laundryStaff(['is_active' => false]);
    $order = walkInOrder();

    $this->actingAs(admin())->put(route('orders.assign', $order), ['assigned_to' => $gone->id]);

    expect($order->fresh()->assigned_to)->toBeNull();
});

it('does not let anyone mark another user\'s notification as read', function () {
    $owner = admin();
    $n = Notification::create(['user_id' => $owner->id, 'title' => 'Hi', 'body' => 'x', 'is_read' => false]);

    $this->actingAs(laundryStaff())->post(route('notifications.read', $n))->assertForbidden();
});

it('enforces payments.manage for taking payments', function () {
    // Someone who processes orders (orders.manage) but has NOT been given
    // payments.manage must not be able to take money.
    $role = Role::create(['name' => 'Washer', 'guard_name' => 'web']);
    $role->syncPermissions(['orders.view', 'orders.manage']);
    $staff = userWithRole('Washer');
    $order = walkInOrder(200);

    $this->actingAs($staff)->post(route('orders.payments.record', $order), ['amount' => 50, 'method' => 'cash']);

    expect($order->fresh()->payments()->count())->toBe(0, 'payment recorded without payments.manage');
});

it('does not let a customer-viewer see a soft-deleted customer by URL', function () {
    $c = Customer::factory()->create();
    $c->delete();

    $this->actingAs(admin())->get(route('customers.show', $c->id))->assertNotFound();
});
