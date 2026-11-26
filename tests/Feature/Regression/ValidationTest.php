<?php

/*
| DATA INPUT & VALIDATION -- bad input must give a clear error, never a
| crash (500) or silently wrong data. A failure means a fixed problem has come back.
*/

use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
use App\Models\ExpenseCategory;
use App\Models\LaundryPackage;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(admin()));

it('refuses absurd expense amounts with a validation error, not a crash', function () {
    $category = ExpenseCategory::create(['name' => 'Soap']);

    $response = $this->post('/expenses', [
        'expense_category_id' => $category->id, 'description' => 'Soap',
        'amount' => '999999999999999', 'expense_date' => now()->toDateString(),
    ]);

    expect($response->status())->not->toBe(500);
    $response->assertSessionHasErrors('amount');
});

it('refuses expenses dated far in the future', function () {
    $category = ExpenseCategory::create(['name' => 'Soap']);

    $this->post('/expenses', [
        'expense_category_id' => $category->id, 'description' => 'Soap',
        'amount' => 50, 'expense_date' => '2999-01-01',
    ])->assertSessionHasErrors('expense_date');
});

it('handles nonsense report dates without crashing', function (string $query) {
    $this->get('/reports?'.$query)->assertStatus(200);
})->with([
    'garbage from' => 'from=not-a-date',
    'garbage to' => 'to=%27%3B--',
    'from after to' => 'from=2026-12-01&to=2026-01-01',
]);

it('handles nonsense report dates on the CSV exports too', function () {
    $this->get('/reports/export/revenue?from=banana')->assertOk();
});

it('escapes customer names on the page (no stored XSS)', function () {
    $c = Customer::factory()->create(['full_name' => '<script>alert(1)</script>']);

    $this->get(route('customers.show', $c))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('neutralises spreadsheet formulas in CSV exports (CSV injection)', function () {
    $c = Customer::factory()->create(['full_name' => '=HYPERLINK("http://evil.test","Click")']);
    $order = walkInOrder(100, $c);
    $this->post(route('orders.payments.record', $order), ['amount' => 100, 'method' => 'cash']);

    // The revenue export writes the raw customer name in its own column.
    $csv = $this->get('/reports/export/revenue?period=all')->streamedContent();

    expect($csv)->toContain('HYPERLINK')
        ->not->toMatch('/(^|,)"?=HYPERLINK/m', 'a cell starts with = and Excel will run it as a formula');
});

it('caps a damage cash payout at what the order was worth', function () {
    $order = walkInOrder(100);
    $record = DamageRecord::create([
        'order_id' => $order->id, 'damage_type_id' => DamageType::factory()->create()->id,
        'item_description' => 'Shirt', 'reported_by' => auth()->id(),
    ]);
    // Walk it through the real workflow to "approved".
    foreach (['under_investigation', 'approved'] as $status) {
        $this->post(route('damage.transition', $record), ['status' => $status]);
    }
    expect($record->fresh()->status)->toBe('approved');

    $this->post(route('damage.resolve', $record), ['resolution_type' => 'cash', 'amount' => 1000000]);

    expect($record->fresh()->resolution)->toBeNull('a 1,000,000 cash payout was accepted on a 100 order');
});

it('limits customer notes so a huge paste can\'t crash the save', function () {
    $response = $this->post('/customers', [
        'full_name' => 'Big Notes', 'phone' => '835190199', 'customer_type' => 'walk_in',
        'notes' => str_repeat('x', 70000), // MySQL TEXT holds 65,535 bytes
    ]);

    expect($response->status())->not->toBe(500);
    $response->assertSessionHasErrors('notes');
});

it('refuses a name that is only spaces', function () {
    $this->post('/customers', ['full_name' => '     ', 'phone' => '835190199', 'customer_type' => 'walk_in'])
        ->assertSessionHasErrors('full_name');
});

it('refuses negative or huge payment amounts', function (mixed $amount) {
    $order = walkInOrder(100);

    $response = $this->post(route('orders.payments.record', $order), ['amount' => $amount, 'method' => 'cash']);

    expect($response->status())->not->toBe(500);
    expect($order->fresh()->payments()->count())->toBe(0);
})->with([-50, '1e20', 'abc']);

it('refuses an unknown payment method', function () {
    $order = walkInOrder(100);

    $this->post(route('orders.payments.record', $order), ['amount' => 50, 'method' => 'bitcoin'])
        ->assertSessionHasErrors('method');
});

// ---- Terminal (Livewire): every public property can be set by the browser.

it('refuses a negative discount or extra charge in the terminal', function (string $field) {
    $customer = Customer::factory()->create();
    $package = LaundryPackage::factory()->create(['base_price' => 100]);

    Livewire::test('laundry-terminal', ['customerId' => $customer->id])
        ->set('selectedPackageId', (string) $package->id)->call('addPackage')
        ->set($field, -500)
        ->set('paymentTiming', 'pay_on_pickup')
        ->call('submitOrder')
        ->assertHasErrors($field);
})->with(['discount', 'walkInExtraCharge']);

it('refuses to apply more store credit than the customer has', function () {
    $customer = Customer::factory()->create();
    $package = LaundryPackage::factory()->create(['base_price' => 100]);

    Livewire::test('laundry-terminal', ['customerId' => $customer->id])
        ->set('selectedPackageId', (string) $package->id)->call('addPackage')
        ->set('creditToApply', 80)
        ->set('paymentTiming', 'pay_on_pickup')
        ->call('submitOrder')
        ->assertHasErrors('creditToApply');
});

it('refuses a cart quantity of zero, negative or absurd', function (int $qty) {
    $customer = Customer::factory()->create();
    $package = LaundryPackage::factory()->create(['base_price' => 100]);

    $c = Livewire::test('laundry-terminal', ['customerId' => $customer->id])
        ->set('selectedPackageId', (string) $package->id)->call('addPackage')
        ->set('cart.0.quantity', $qty)
        ->set('paymentTiming', 'pay_on_pickup')
        ->call('submitOrder');

    $order = $customer->orders()->first();
    expect($order === null || ($order->subtotal > 0 && $order->subtotal <= 100 * 100))->toBeTrue("quantity {$qty} produced subtotal ".($order?->subtotal ?? 'none'));
})->with([0, -3, 1000000]);
