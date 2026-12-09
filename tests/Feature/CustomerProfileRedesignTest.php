<?php

namespace Tests\Feature;

use App\Models\CreditTransaction;
use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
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
 * The redesigned customer profile: header card with the "owes" line, stat
 * tiles, tab counts, the Overview's titled rows (Subscription, Money,
 * Orders & details, Collections) and "Pay all" through the Collect pop-up.
 */
class CustomerProfileRedesignTest extends TestCase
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

    protected function subscriptionFor(Customer $customer, float $price = 150): Subscription
    {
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

    public function test_the_overview_has_the_titled_rows_in_order_and_every_card(): void
    {
        $customer = Customer::factory()->subscription()->create(['notes' => 'No starch']);
        $this->subscriptionFor($customer);
        $this->unpaidOrder($customer, 100);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('data-profile-header', false)
            ->assertSeeInOrder(['Customer &amp; subscription', 'Orders &amp; payments', 'Balances &amp; notes', 'Collections'], false)
            // Top row: four cards, customer info first.
            ->assertSeeInOrder(['data-profile-top-row', 'Customer information', 'Current cycle', 'Manage subscription', 'Quick actions', 'Orders &amp; payments'], false)
            // Orders and payment summary share a row; balances sit next to the notes.
            ->assertSeeInOrder(['Orders &amp; payments', 'Recent orders', 'Payment summary', 'Balances &amp; notes', 'Open balances', 'Customer notes', 'No starch', 'Collection schedule'], false);
    }

    public function test_the_notes_card_shows_even_without_notes(): void
    {
        $customer = Customer::factory()->create(['notes' => null]);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-customer-notes', false)
            ->assertSee('No notes yet.')
            ->assertSee('Add a note');
    }

    public function test_a_customer_who_owes_gets_the_owes_line_pay_all_and_the_collect_pop_up(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $this->subscriptionFor($customer, 150);

        // Owing only the subscription fee: Use Subscription still works.
        $this->get(route('customers.show', $customer))
            ->assertSee('data-profile-owes', false)
            ->assertSee('Owes GMD 150.00.')
            ->assertSee('Use Subscription still works.')
            ->assertSee('Pay all GMD 150.00')
            ->assertSee('data-settle-balance', false)
            ->assertSee('data-profile-collect', false);

        // An unpaid walk-in order locks it too.
        $this->unpaidOrder($customer, 100);
        $this->get(route('customers.show', $customer))
            ->assertSee('Owes GMD 250.00.')
            ->assertSee('An unpaid walk-in order locks Use Subscription too.')
            ->assertDontSee('Use Subscription still works.');
    }

    public function test_a_paid_up_customer_has_no_owes_line_or_pay_all(): void
    {
        $customer = Customer::factory()->create();

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertDontSee('data-profile-owes', false)
            ->assertDontSee('data-pay-all', false)
            ->assertDontSee('data-profile-collect', false)
            ->assertDontSee('Balance Due');
    }

    public function test_pay_all_opens_straight_on_the_customer_and_reloads_the_profile_after(): void
    {
        $customer = Customer::factory()->create();
        $older = $this->unpaidOrder($customer, 200, daysAgo: 20);
        $newer = $this->unpaidOrder($customer, 100, daysAgo: 2);

        Livewire::test('dashboard-collect', ['forCustomer' => $customer->id])
            ->assertDontSee('Outstanding Balance')
            ->dispatch('open-collect')
            ->assertSet('open', true)
            ->assertSet('customerId', $customer->id)
            ->assertSee('Take payment')
            ->assertDontSee('Back to the list')
            ->set('amount', '250')
            ->call('record')
            ->assertHasNoErrors()
            ->assertSet('done.paid', 250.0)
            ->assertDontSee('Collect another')
            ->call('closeModal')
            ->assertRedirect(route('customers.show', $customer));

        // Oldest first.
        $this->assertSame(0.0, $older->fresh()->balanceDue());
        $this->assertSame(50.0, $newer->fresh()->balanceDue());
        $this->assertSame(250.0, (float) Payment::sum('amount'));
    }

    public function test_scheduled_collections_offer_collect_skip_and_cancel(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $this->subscriptionFor($customer);

        $this->get(route('customers.show', $customer))
            ->assertSee('Collection schedule')
            ->assertSee('Cancel this collection outright? No order will be created.')
            ->assertSee("'cancel-", false);
    }

    public function test_staff_who_cannot_take_payments_see_no_pay_buttons(): void
    {
        $role = Role::create(['name' => 'Viewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['customers.view', 'payments.view', 'terminal.use']);
        $viewer = User::factory()->create();
        $viewer->syncRoles(['Viewer']);
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 90);

        $this->actingAs($viewer)
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Owes GMD 90.00.')
            ->assertSee('Settle Outstanding Balance')
            ->assertSee('Ask a manager to take this payment.')
            ->assertDontSee('data-pay-all', false)
            ->assertDontSee('data-profile-collect', false);
    }

    public function test_the_packages_tab_shows_a_card_per_subscription(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $subscription = $this->subscriptionFor($customer, 450);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-tab-packages', false)
            ->assertSee($subscription->subscriptionPackage->name)
            ->assertSee('GMD 450')
            ->assertSee('cycle: 0 of 2 pickups used')
            // Owes the first cycle's fee, so a new subscription is locked.
            ->assertSee('Settle the outstanding balance first');
    }

    public function test_the_orders_tab_has_summary_filters_and_balances(): void
    {
        $customer = Customer::factory()->create();
        $unpaid = $this->unpaidOrder($customer, 120);
        $paid = $this->unpaidOrder($customer, 80, daysAgo: 1);
        Payment::create(['order_id' => $paid->id, 'amount' => 80, 'method' => 'cash']);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-tab-orders', false)
            ->assertSee('In the shop')
            ->assertSee('GMD 120.00 owed')
            ->assertSee('data-tags="walk unpaid"', false)
            ->assertSee('data-search="'.strtolower($unpaid->order_number).'"', false)
            ->assertSee('GMD 120.00 due')
            ->assertSee('Paid in full')
            ->assertSee('Search order number…');
    }

    public function test_the_payments_tab_has_summary_and_what_each_payment_was_for(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->unpaidOrder($customer, 300);
        Payment::create(['order_id' => $order->id, 'amount' => 200, 'method' => 'wave']);
        Payment::create(['order_id' => $order->id, 'amount' => 100, 'method' => 'wave']);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-tab-payments', false)
            ->assertSee('Paid in total')
            ->assertSee('GMD 300.00')
            ->assertSee('2 of 2 payments')
            ->assertSee('Walk-in order')
            ->assertSee('data-tags="order"', false);
    }

    public function test_the_damage_tab_shows_each_report_with_its_outcome(): void
    {
        $customer = Customer::factory()->create();
        DamageRecord::create([
            'order_id' => $this->unpaidOrder($customer)->id,
            'damage_type_id' => DamageType::factory()->create(['name' => 'Colour bleed'])->id,
            'item_description' => 'White shirt',
            'reported_by' => $this->admin->id,
        ]);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-tab-damage', false)
            ->assertSee('Colour bleed')
            ->assertSee('White shirt')
            ->assertSee('Waiting for a manager to review');
    }

    public function test_the_credit_tab_shows_the_balance_totals_and_history(): void
    {
        $customer = Customer::factory()->create();
        CreditTransaction::create(['customer_id' => $customer->id, 'type' => 'credit', 'amount' => 300, 'balance_after' => 300, 'notes' => 'Damage payout']);
        CreditTransaction::create(['customer_id' => $customer->id, 'type' => 'debit', 'amount' => 200, 'balance_after' => 100, 'notes' => 'Applied to a fee']);

        $this->get(route('customers.show', $customer))
            ->assertSee('data-tab-credit', false)
            ->assertSee('Store credit now')
            ->assertSee('Balance after <span class="font-mono">GMD 100.00</span>', false)
            ->assertSee('Damage payout')
            ->assertSee('+ GMD 300.00')
            ->assertSee('− GMD 200.00')
            ->assertSee('Balance after');
    }

    public function test_tabs_show_counts(): void
    {
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 50);
        $this->unpaidOrder($customer, 60);

        $this->get(route('customers.show', $customer))
            ->assertSeeInOrder(['Orders', '<span class="ml-1 font-mono text-[11px] opacity-75">2</span>'], false);
    }
}
