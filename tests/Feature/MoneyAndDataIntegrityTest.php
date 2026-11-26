<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Support\CollectionScheduler;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 3 of the security plan: who may take money, the order-assignment
 * boundary everywhere, and deletes that would lose money or history.
 */
class MoneyAndDataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['Admin']);
    }

    protected function order(float $total = 200, ?Customer $customer = null, array $attributes = []): Order
    {
        return Order::create(array_merge([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => ($customer ?? Customer::factory()->create())->id,
            'order_source' => 'walk_in',
            'subtotal' => $total,
        ], $attributes))->fresh();
    }

    /** Processes orders but may NOT take money. */
    protected function noPaymentsStaff(): User
    {
        $role = Role::create(['name' => 'Washer', 'guard_name' => 'web']);
        $role->syncPermissions(['orders.view', 'orders.manage', 'terminal.use', 'customers.view', 'catalog.view']);
        $user = User::factory()->create();
        $user->syncRoles(['Washer']);

        return $user;
    }

    // ---- payments.manage ---------------------------------------------------

    public function test_laundry_staff_can_still_take_payments(): void
    {
        $staff = User::factory()->create();
        $staff->syncRoles(['Laundry']);
        $order = $this->order();

        $this->assertTrue($staff->can('payments.manage'));
        $this->actingAs($staff)->post(route('orders.payments.record', $order), ['amount' => 50, 'method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $order->payments()->count());
    }

    public function test_staff_without_payments_manage_cannot_take_money_anywhere(): void
    {
        $staff = $this->noPaymentsStaff();
        $order = $this->order();

        // Record Payment route.
        $this->actingAs($staff)->post(route('orders.payments.record', $order), ['amount' => 50, 'method' => 'cash'])->assertForbidden();
        $this->assertSame(0, $order->payments()->count());

        // The order page shows no Record Payment button.
        $this->actingAs($staff)->get(route('orders.show', $order))->assertOk()->assertDontSee('Record Payment</button>', false);

        // Terminal checkout with Pay now.
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => 100]);
        Livewire::actingAs($staff)->test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $package->id)->call('addPackage')
            ->set('paymentTiming', 'pay_now')->set('customAmount', 100)->set('paymentMethod', 'cash')
            ->call('submitOrder')
            ->assertHasErrors('customAmount');
        $this->assertSame(0, $customer->orders()->count());
    }

    public function test_staff_without_payments_manage_can_still_record_pay_later_orders(): void
    {
        $staff = $this->noPaymentsStaff();
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => 100]);

        Livewire::actingAs($staff)->test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $package->id)->call('addPackage')
            ->set('paymentTiming', 'pay_on_pickup')
            ->call('submitOrder')
            ->assertHasNoErrors();

        $this->assertSame(1, $customer->orders()->count());
    }

    public function test_the_grant_migration_adds_payments_manage_to_laundry_without_touching_its_other_permissions(): void
    {
        $laundry = Role::findByName('Laundry');
        $laundry->revokePermissionTo('payments.manage');
        $laundry->givePermissionTo('reports.view'); // an Admin's own tweak

        (require database_path('migrations/2026_11_26_000001_grant_payments_manage_to_laundry.php'))->up();

        $laundry = $laundry->fresh();
        $this->assertTrue($laundry->hasPermissionTo('payments.manage'));
        $this->assertTrue($laundry->hasPermissionTo('reports.view'), 'the migration wiped an Admin\'s own change');
    }

    // ---- Order assignment boundary -----------------------------------------

    public function test_assignment_scoping_covers_receipts_and_damage_reports(): void
    {
        Setting::set('order.assignment_enabled', 'true', 'order', 'boolean');
        [$mine, $theirs] = [User::factory()->create(), User::factory()->create()];
        $mine->syncRoles(['Laundry']);
        $theirs->syncRoles(['Laundry']);
        $order = $this->order(attributes: ['assigned_to' => $theirs->id]);
        $type = DamageType::factory()->create();

        $this->actingAs($mine)->get(route('orders.receipt', $order))->assertForbidden();
        $this->actingAs($mine)->get(route('damage.create', $order))->assertForbidden();
        $this->actingAs($mine)->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Shirt'])->assertForbidden();
        $this->assertSame(0, DamageRecord::count());

        // The assigned person can.
        $this->actingAs($theirs)->get(route('orders.receipt', $order))->assertOk();
        $this->actingAs($theirs)->get(route('damage.create', $order))->assertOk();
    }

    public function test_orders_cannot_be_assigned_to_deactivated_staff(): void
    {
        $gone = User::factory()->create(['is_active' => false, 'name' => 'Lamin Sowe']);
        $gone->syncRoles(['Laundry']);
        $order = $this->order();

        $this->actingAs($this->admin)->put(route('orders.assign', $order), ['assigned_to' => $gone->id])
            ->assertSessionHasErrors(['assigned_to' => "Lamin Sowe's account is deactivated, so they can't work on orders."]);

        $this->assertNull($order->fresh()->assigned_to);
    }

    // ---- Deletes that would lose money or history ---------------------------

    public function test_a_customer_who_owes_money_cannot_be_deleted(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Isatou Ceesay']);
        $this->order(300, $customer);

        $this->actingAs($this->admin)->from(route('customers.index'))->delete(route('customers.destroy', $customer))
            ->assertSessionHasErrors(['customer' => 'Isatou Ceesay still owes GMD 300.00. Settle it before deleting them.']);

        $this->assertNotNull(Customer::find($customer->id));
        $this->actingAs($this->admin)->get(route('customers.index'))->assertSee('still owes GMD 300.00');
    }

    public function test_a_customer_with_a_live_subscription_cannot_be_deleted(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $sub = Subscription::create([
            'customer_id' => $customer->id,
            'subscription_package_id' => SubscriptionPackage::factory()->create()->id,
            'status' => 'active', 'start_date' => now()->toDateString(),
            'collections_per_month' => 1, 'collection_type' => 'non_scheduled', 'max_clothes_per_cycle' => 50,
        ]);
        CollectionScheduler::scheduleFirstCycle($sub);
        // Pay the cycle so it's the subscription (not a debt) that blocks it.
        $sub->currentCycle()->payments()->create(['subscription_id' => $sub->id, 'amount' => $sub->currentCycle()->monthly_price_snapshot, 'method' => 'cash', 'received_by' => $this->admin->id]);

        $this->actingAs($this->admin)->delete(route('customers.destroy', $customer))->assertSessionHasErrors('customer');

        $this->assertNotNull(Customer::find($customer->id));
    }

    public function test_a_settled_customer_can_still_be_deleted(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin)->delete(route('customers.destroy', $customer))->assertSessionHasNoErrors();

        $this->assertNull(Customer::find($customer->id));
    }

    public function test_a_package_that_orders_used_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $customer = Customer::factory()->create();
        $used = LaundryPackage::factory()->create(['name' => 'Wash & Fold', 'base_price' => 100]);
        Livewire::actingAs($this->admin)->test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $used->id)->call('addPackage')
            ->set('paymentTiming', 'pay_on_pickup')->call('submitOrder');

        $this->actingAs($this->admin)->delete(route('catalog.packages.laundry.destroy', $used))
            ->assertSessionHasErrors(['package' => '"Wash & Fold" is on 1 order, so it can\'t be deleted. Edit it and untick Active to stop offering it.']);
        $this->assertNotNull(LaundryPackage::find($used->id));

        $unused = LaundryPackage::factory()->create();
        $this->actingAs($this->admin)->delete(route('catalog.packages.laundry.destroy', $unused))->assertSessionHasNoErrors();
        $this->assertNull(LaundryPackage::find($unused->id));
    }

    // ---- Damage payouts ----------------------------------------------------

    public function test_a_damage_payout_is_capped_at_the_order_total(): void
    {
        $this->actingAs($this->admin);
        $order = $this->order(100);
        $record = DamageRecord::create([
            'order_id' => $order->id, 'damage_type_id' => DamageType::factory()->create()->id,
            'item_description' => 'Shirt', 'reported_by' => $this->admin->id,
        ]);
        foreach (['under_investigation', 'approved'] as $status) {
            $this->post(route('damage.transition', $record), ['status' => $status]);
        }

        $this->post(route('damage.resolve', $record), ['resolution_type' => 'cash', 'amount' => 150])
            ->assertSessionHasErrors(['amount' => 'The payout can\'t be more than the order total (GMD 100.00).']);
        $this->assertNull($record->fresh()->resolution);

        $this->post(route('damage.resolve', $record), ['resolution_type' => 'cash', 'amount' => 100])->assertSessionHasNoErrors();
        $this->assertNotNull($record->fresh()->resolution);
    }

    // ---- Confirm dialogs ---------------------------------------------------

    public function test_names_in_confirm_dialogs_cannot_break_out_into_script(): void
    {
        $evil = "x'); alert(1); ('";
        Customer::factory()->create(['full_name' => $evil]);

        $html = $this->actingAs($this->admin)->get(route('customers.index'))->getContent();

        // The raw name must never sit inside confirm('...') unescaped.
        $this->assertStringNotContainsString("confirm('Delete x'); alert(1)", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('return confirm(', $html);
    }
}
