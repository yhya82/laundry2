<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Support\CollectionScheduler;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A customer who owes money is caught the moment they're picked in the
 * Terminal (not when the order is submitted), can pay it off right there
 * (oldest debt first), and can't start a new order or subscription until
 * nothing is owed.
 */
class TerminalOutstandingBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['Admin']);
        $this->actingAs($this->admin);
    }

    /** An unpaid walk-in order, dated $daysAgo (created directly, not via the Terminal, which now blocks a debtor's second order). */
    protected function unpaidOrder(Customer $customer, float $price = 200, int $daysAgo = 10): Order
    {
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => $customer->id,
            'order_source' => 'walk_in',
            'subtotal' => $price,
        ]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subDays($daysAgo)]);

        return $order->fresh();
    }

    /** A subscription customer whose first cycle (starting today) is unpaid. */
    protected function unpaidSubscription(float $price = 150): Subscription
    {
        $customer = Customer::factory()->subscription()->create();
        $subscription = Subscription::create([
            'customer_id' => $customer->id,
            'subscription_package_id' => SubscriptionPackage::factory()->create(['monthly_price' => $price])->id,
            'status' => 'active',
            'start_date' => now()->toDateString(),
            'collections_per_month' => 2,
            'collection_type' => 'non_scheduled',
            'max_clothes_per_cycle' => 80,
        ]);
        CollectionScheduler::scheduleFirstCycle($subscription);

        return $subscription->fresh();
    }

    public function test_a_customer_who_owes_is_blocked_as_soon_as_they_are_selected(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Isatou Ceesay']);
        $order = $this->unpaidOrder($customer, 200);
        $package = LaundryPackage::factory()->create(['base_price' => 80]);

        // The search result already says so.
        Livewire::test('laundry-terminal')
            ->set('customerSearch', 'Isatou')
            ->assertSee('Owes GMD 200.00');

        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertSee('data-outstanding-balance', false)
            ->assertSee('Owes GMD 200.00')
            ->assertSee('Order '.$order->order_number)
            ->assertSee('Settle the outstanding balance to choose a package.')
            ->assertDontSee('Select a package…');

        // Even if a package is forced through, nothing goes in the cart.
        $terminal->set('selectedPackageId', (string) $package->id)->call('addPackage')->assertSet('cart', []);
    }

    public function test_paying_the_whole_balance_goes_oldest_first_and_unlocks_the_order(): void
    {
        $subscription = $this->unpaidSubscription(150);  // cycle starts today
        $customer = $subscription->customer;
        $order = $this->unpaidOrder($customer, 200, daysAgo: 10); // older

        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertSet('blockedByBalance', true)
            ->call('openSettleBalance')
            ->assertSet('settlingBalance', true)
            ->assertSet('settleAmount', null)   // never pre-filled
            ->call('settleBalance')
            ->assertHasErrors(['settleAmount' => 'required'])
            ->set('settleAmount', 350)
            ->set('settleMethod', 'wave')
            ->call('settleBalance')
            ->assertHasNoErrors();

        $this->assertSame(0.0, $order->fresh()->balanceDue());
        $this->assertSame(0.0, $subscription->currentCycle()->balanceDue());
        $this->assertSame(2, Payment::where('method', 'wave')->count());

        $terminal->assertSet('settlingBalance', false)
            ->assertSet('blockedByBalance', false)
            ->assertDontSee('data-outstanding-balance', false)
            ->assertSee('data-balance-settled', false)
            ->assertSee('GMD 350.00 received');
    }

    public function test_a_part_payment_covers_the_oldest_debt_first_and_stays_blocked(): void
    {
        $customer = Customer::factory()->create();
        $older = $this->unpaidOrder($customer, 200, daysAgo: 20);
        $newer = $this->unpaidOrder($customer, 100, daysAgo: 2);

        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openSettleBalance')
            ->set('settleAmount', 250)
            ->call('settleBalance')
            ->assertHasNoErrors();

        $this->assertSame(0.0, $older->fresh()->balanceDue());
        $this->assertSame(50.0, $newer->fresh()->balanceDue());

        $terminal->assertSet('blockedByBalance', true)
            ->assertSee('Owes GMD 50.00')
            ->assertSee('GMD 250.00 received so far.');
    }

    public function test_paying_more_than_is_owed_is_refused_and_nothing_is_recorded(): void
    {
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 200);
        $before = Payment::count();

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openSettleBalance')
            ->set('settleAmount', 500)
            ->call('settleBalance')
            ->assertHasErrors('settle');

        $this->assertSame($before, Payment::count());
    }

    public function test_walk_in_use_subscription_and_new_subscription_are_all_refused_while_owing(): void
    {
        $subscription = $this->unpaidSubscription();
        $customer = $subscription->customer;

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->set('forceWalkIn', true)
            ->assertSet('forceWalkIn', false)
            ->call('useExistingSubscription')
            ->assertSet('collectionId', null)
            ->assertDontSee('Walk-in Order');

        // A subscription customer with no active subscription who owes on an old order.
        $other = Customer::factory()->subscription()->create();
        $this->unpaidOrder($other, 100);

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $other->id)
            ->assertDontSee('Set up subscription')
            ->call('openSubscriptionSetup')
            ->assertSet('settingUpSubscription', false);

        // The customer profile hides New Subscription too.
        $this->get(route('customers.show', $other))
            ->assertOk()
            ->assertDontSee("\$dispatch('open-panel', 'new-subscription')", false)
            ->assertSee('Settle Outstanding Balance');
    }

    public function test_staff_who_cant_take_payments_see_the_balance_but_no_pay_button(): void
    {
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 200);

        Role::create(['name' => 'Till', 'guard_name' => 'web'])->givePermissionTo('terminal.use');
        $till = User::factory()->create();
        $till->syncRoles(['Till']);

        Livewire::actingAs($till)->test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertSee('Owes GMD 200.00')
            ->assertSee('Ask a manager to take this payment.')
            ->assertDontSee('Pay balance')
            ->call('openSettleBalance')
            ->assertSet('settlingBalance', false)
            ->call('settleBalance')
            ->assertForbidden();
    }

    public function test_a_customer_who_owes_nothing_is_not_blocked(): void
    {
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => 80]);

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertDontSee('data-outstanding-balance', false)
            ->set('selectedPackageId', (string) $package->id)
            ->call('addPackage')
            ->assertCount('cart', 1);
    }
}
