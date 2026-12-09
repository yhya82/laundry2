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
            ->set('settleConfirmed', true)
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

    public function test_paying_more_than_is_owed_by_other_is_refused_and_nothing_is_recorded(): void
    {
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 200);
        $before = Payment::count();

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openSettleBalance')
            ->set('settleMethod', 'other')
            ->set('settleMethodNote', 'Bank transfer')
            ->set('settleAmount', 500)
            ->call('settleBalance')
            ->assertHasErrors('settle');

        $this->assertSame($before, Payment::count());
    }

    public function test_cash_over_the_balance_records_only_what_is_owed_and_shows_the_change(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->unpaidOrder($customer, 200);

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openSettleBalance')
            ->set('settleAmount', 500)
            ->assertSee('data-settle-change', false)
            ->assertSee('GMD 300.00')
            ->call('settleBalance')
            ->assertHasNoErrors()
            ->assertSet('settledChange', 300.0)
            ->assertSee('Change given: GMD 300.00');

        $this->assertSame(0.0, $order->fresh()->balanceDue());
        $this->assertSame(200.0, (float) Payment::where('order_id', $order->id)->sum('amount'));
    }

    public function test_wave_pays_the_whole_balance_and_needs_the_confirm_tick(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->unpaidOrder($customer, 200);

        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openSettleBalance')
            ->set('settleMethod', 'wave')
            ->assertSee('Check this to confirm payment')
            ->call('settleBalance')
            ->assertHasErrors(['settleConfirmed' => 'accepted']);

        $this->assertSame(200.0, $order->fresh()->balanceDue());

        $terminal->set('settleConfirmed', true)->call('settleBalance')->assertHasNoErrors();

        $this->assertSame(0.0, $order->fresh()->balanceDue());
        $this->assertSame('wave', Payment::where('order_id', $order->id)->value('method'));
    }

    public function test_walk_in_and_new_subscription_are_refused_while_owing(): void
    {
        $subscription = $this->unpaidSubscription();
        $customer = $subscription->customer;

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->set('forceWalkIn', true)
            ->assertSet('forceWalkIn', false)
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

    // ---- Use Subscription while owing ---------------------------------------
    // Owing ONLY subscription fees still allows recording a visit on the
    // running subscription; an unpaid WALK-IN order blocks that too.

    public function test_owing_only_subscription_fees_still_allows_use_subscription(): void
    {
        $subscription = $this->unpaidSubscription(); // only the cycle fee is owed
        $customer = $subscription->customer;

        // Terminal: the balance card offers Use Subscription, and it works.
        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertSee('data-outstanding-balance', false)
            ->assertSee('data-use-subscription-while-owing', false)
            ->assertSee('Walk-in orders and renewals are locked until this is paid.')
            ->call('useExistingSubscription')
            ->assertNotSet('collectionId', null);

        // ...while a walk-in is still refused.
        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->set('forceWalkIn', true)
            ->assertSet('forceWalkIn', false);

        // Profile: Use Subscription sits next to Settle Outstanding Balance,
        // and its link drops straight into recording the visit.
        $this->get(route('customers.show', $customer))
            ->assertSee('Settle Outstanding Balance')
            ->assertSee('data-use-subscription-while-owing', false);
        Livewire::withQueryParams([])->test('laundry-terminal', ['customerId' => $customer->id])
            ->assertNotSet('collectionId', null);
    }

    public function test_an_unpaid_walk_in_order_blocks_use_subscription_everywhere(): void
    {
        $subscription = $this->unpaidSubscription();
        $customer = $subscription->customer;
        $this->unpaidOrder($customer, 120); // a walk-in order on top of the cycle fee

        // Terminal button: refused, with the reason shown.
        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertDontSee('data-use-subscription-while-owing', false)
            ->assertSee('An unpaid walk-in order must be settled before recording a visit on their subscription.')
            ->call('useExistingSubscription')
            ->assertSet('collectionId', null);

        // A direct ?customer= link doesn't slip into the visit either.
        Livewire::test('laundry-terminal', ['customerId' => $customer->id])
            ->assertSet('collectionId', null)
            ->assertSee('data-outstanding-balance', false);

        // Nor does "Record collection" from the Collections page.
        $collection = $subscription->currentCycle()->collections()->where('status', 'scheduled')->first();
        Livewire::test('laundry-terminal', ['collectionId' => $collection->id])
            ->assertSet('collectionId', null)
            ->assertSet('customerId', $customer->id);

        // Profile: no Use Subscription link.
        $this->get(route('customers.show', $customer))
            ->assertSee('Settle Outstanding Balance')
            ->assertDontSee('data-use-subscription-while-owing', false);
    }

    public function test_once_the_walk_in_order_is_paid_use_subscription_comes_back(): void
    {
        $subscription = $this->unpaidSubscription();
        $customer = $subscription->customer;
        $order = $this->unpaidOrder($customer, 120);

        $this->post(route('orders.payments.record', $order), ['amount' => 120, 'method' => 'cash'])->assertSessionHasNoErrors();

        // Only the cycle fee is left: Use Subscription is offered again.
        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->assertSee('data-use-subscription-while-owing', false);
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
