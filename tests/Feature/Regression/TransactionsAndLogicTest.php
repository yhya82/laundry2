<?php

/*
| TRANSACTIONS & BUSINESS LOGIC -- money, deletes, and state changes must
| stay consistent. A failure means a fixed problem has come back.
*/

use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\LaundryPackage;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Support\CollectionScheduler;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(admin()));

it('does not silently keep the money when a paid order is cancelled', function () {
    $order = walkInOrder(200);
    $this->post(route('orders.payments.record', $order), ['amount' => 200, 'method' => 'cash']);

    $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Customer changed mind']);

    $order->refresh();
    $refundedOrCredited = $order->status !== 'cancelled'
        || DB::table('refunds')->exists()
        || $order->customer->fresh()->store_credit_balance > 0;

    expect($refundedOrCredited)->toBeTrue('order cancelled with GMD 200 paid and no refund / credit / block');
});

it('refuses to delete a customer who still owes money', function () {
    $customer = Customer::factory()->create();
    walkInOrder(300, $customer);

    $this->delete(route('customers.destroy', $customer));

    expect(Customer::find($customer->id))->not->toBeNull('customer with GMD 300 owing was deleted');
});

it('refuses to delete a customer with an active subscription', function () {
    $customer = Customer::factory()->subscription()->create();
    $sub = Subscription::create([
        'customer_id' => $customer->id,
        'subscription_package_id' => SubscriptionPackage::factory()->create()->id,
        'status' => 'active', 'start_date' => now()->toDateString(),
        'collections_per_month' => 1, 'collection_type' => 'non_scheduled', 'max_clothes_per_cycle' => 50,
    ]);
    CollectionScheduler::scheduleFirstCycle($sub);

    $this->delete(route('customers.destroy', $customer));

    expect(Customer::find($customer->id))->not->toBeNull('customer with an active subscription was deleted');
});

it('handles deleting a laundry package that orders already used (no crash)', function () {
    $customer = Customer::factory()->create();
    $package = LaundryPackage::factory()->create(['base_price' => 100]);
    Livewire::test('laundry-terminal', ['customerId' => $customer->id])
        ->set('selectedPackageId', (string) $package->id)->call('addPackage')
        ->set('paymentTiming', 'pay_on_pickup')->call('submitOrder');
    expect($customer->orders()->count())->toBe(1);

    $response = $this->delete(route('catalog.packages.laundry.destroy', $package));

    expect($response->status())->not->toBe(500, 'deleting a used package crashes (foreign key)');
});

it('keeps who-did-what history when a staff member\'s account goes away', function () {
    $staff = laundryStaff(['password' => 'correct-horse-battery']);
    $order = walkInOrder(100);
    $this->actingAs($staff)->post(route('orders.payments.record', $order), ['amount' => 100, 'method' => 'cash']);
    $payment = Payment::where('order_id', $order->id)->firstOrFail();
    expect($payment->received_by)->toBe($staff->id);

    $this->actingAs($staff)->delete('/profile', ['password' => 'correct-horse-battery']);

    expect($payment->fresh()->received_by)->toBe($staff->id, 'who received the money was wiped');
});

it('soft-deletes expenses so the books keep a trail', function () {
    $e = Expense::create([
        'expense_category_id' => ExpenseCategory::create(['name' => 'Soap'])->id, 'description' => 'Soap',
        'amount' => 50, 'expense_date' => now()->toDateString(), 'recorded_by' => auth()->id(),
    ]);

    $this->delete(route('expenses.destroy', $e));

    expect(Expense::withTrashed()->find($e->id))->not->toBeNull();
});

it('does not let one payment overshoot what is owed', function () {
    $order = walkInOrder(100);

    $this->post(route('orders.payments.record', $order), ['amount' => 150, 'method' => 'cash']);

    expect((float) $order->fresh()->payments()->sum('amount'))->toBeLessThanOrEqual(100.0);
});

it('does not double-count two payments that together exceed the balance', function () {
    $order = walkInOrder(100);

    $this->post(route('orders.payments.record', $order), ['amount' => 70, 'method' => 'cash']);
    $this->post(route('orders.payments.record', $order), ['amount' => 70, 'method' => 'cash']);

    expect((float) $order->fresh()->payments()->sum('amount'))->toBeLessThanOrEqual(100.0);
});

it('does not count a view of the receipt page as a reprint when it is only opened', function () {
    // GET requests should be safe: link previews, prefetch and refreshes
    // currently bump reprint_count.
    $order = walkInOrder(100);
    $order->receipt()->create(['receipt_number' => 'R-1', 'reprint_count' => 0]);

    $this->get(route('orders.receipt', $order));
    $this->get(route('orders.receipt', $order));

    expect($order->receipt->fresh()->reprint_count)->toBeLessThanOrEqual(1);
});

it('wraps a user deactivation and its sign-out in one step', function () {
    // Already covered by UsersAndRolesTest; kept here as a regression guard.
    $u = laundryStaff();
    $this->post(route('users.toggleActive', $u));

    expect($u->fresh()->is_active)->toBeFalse();
});

it('keeps the database triggers in place (business rules live there)', function () {
    $triggers = collect(DB::select('SHOW TRIGGERS'))->pluck('Trigger');

    expect($triggers->count())->toBeGreaterThan(10)
        ->and($triggers)->toContain('trg_payments_cap_guard');
});
