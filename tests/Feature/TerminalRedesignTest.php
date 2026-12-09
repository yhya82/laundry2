<?php

namespace Tests\Feature;

use App\Models\ClothingItem;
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
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The redesigned Terminal (2026-12-09): payment method before amount,
 * Wave/APS pay the full amount behind a confirm tick, cash gives change,
 * a visit can be recorded while the cycle still owes, and the Services &
 * packages list.
 */
class TerminalRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);
        $this->actingAs($admin);
    }

    protected function walkInWithPackage(float $price = 400)
    {
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => $price]);

        return [$customer, Livewire::test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $package->id)
            ->call('addPackage')];
    }

    /** An active subscription whose current cycle fee (500) is unpaid. */
    protected function subscriptionOwingThisCycle(): Subscription
    {
        $customer = Customer::factory()->subscription()->create();
        $package = SubscriptionPackage::factory()->create(['monthly_price' => 500]);

        $subscription = Subscription::create([
            'customer_id' => $customer->id,
            'subscription_package_id' => $package->id,
            'status' => 'active',
            'start_date' => now(),
            'collections_per_month' => 2,
            'collection_type' => 'non_scheduled',
            'max_clothes_per_cycle' => 80,
        ]);
        CollectionScheduler::scheduleFirstCycle($subscription);

        return $subscription->fresh();
    }

    public function test_wave_pays_the_full_amount_without_an_amount_field_once_confirmed(): void
    {
        [$customer, $terminal] = $this->walkInWithPackage(400);

        $terminal->set('paymentMethod', 'wave')
            ->assertSee('data-transfer-amount', false)
            ->assertDontSee('id="cart-amount"', false)
            ->assertSee('Check this to confirm payment')
            ->call('submitOrder')
            ->assertHasErrors(['paymentConfirmed' => 'accepted']);

        $this->assertSame(0, $customer->orders()->count());

        $terminal->set('paymentConfirmed', true)->call('submitOrder')->assertHasNoErrors();

        $order = $customer->orders()->first();
        $this->assertSame(0.0, $order->balanceDue());
        $this->assertSame('wave', $order->payments()->value('method'));
    }

    public function test_changing_the_method_clears_the_confirm_tick(): void
    {
        [, $terminal] = $this->walkInWithPackage();

        $terminal->set('paymentMethod', 'aps')
            ->set('paymentConfirmed', true)
            ->set('paymentMethod', 'wave')
            ->assertSet('paymentConfirmed', false);
    }

    public function test_cash_over_the_total_records_the_total_and_shows_the_change(): void
    {
        [$customer, $terminal] = $this->walkInWithPackage(400);

        $terminal->set('paymentMethod', 'cash')
            ->set('customAmount', 500)
            ->assertSee('data-change-due', false)
            ->assertSee('GMD 100.00')
            ->call('submitOrder')
            ->assertHasNoErrors();

        $order = $customer->orders()->first();
        $this->assertSame(400.0, (float) $order->payments()->sum('amount'));
        $this->assertSame(0.0, $order->balanceDue());
    }

    public function test_other_can_still_not_be_more_than_is_due(): void
    {
        [$customer, $terminal] = $this->walkInWithPackage(400);

        $terminal->set('paymentMethod', 'other')
            ->set('paymentMethodNote', 'Bank transfer')
            ->set('customAmount', 500)
            ->call('submitOrder')
            ->assertHasErrors(['customAmount' => 'max']);

        $this->assertSame(0, $customer->orders()->count());
    }

    public function test_store_credit_checkbox_applies_as_much_credit_as_fits(): void
    {
        [$customer, $terminal] = $this->walkInWithPackage(400);
        $customer->creditTransactions()->create(['type' => 'credit', 'amount' => 75, 'balance_after' => 75]);

        $terminal->call('toggleStoreCredit')
            ->assertSet('useStoreCredit', true)
            ->assertSet('creditToApply', 75.0)
            ->set('paymentTiming', 'pay_on_pickup')
            ->call('submitOrder')
            ->assertHasNoErrors();

        $order = $customer->orders()->first();
        $this->assertSame(325.0, $order->balanceDue());
    }

    public function test_a_visit_can_be_recorded_while_this_cycle_still_owes(): void
    {
        $subscription = $this->subscriptionOwingThisCycle();
        $item = ClothingItem::factory()->create();
        LaundryPackage::factory()->create(); // the visit's hidden container line

        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('useExistingSubscription')
            ->assertSee('Outstanding balance for this cycle')
            ->assertSee('data-cycle-outstanding', false)
            ->call('addClothingItem', 0, $item->id)
            ->call('submitOrder')
            ->assertHasNoErrors();

        $this->assertSame(1, Order::where('order_source', 'subscription')->count());
        $this->assertSame(500.0, $subscription->currentCycle()->balanceDue());
        $this->assertSame(0, Payment::count());
    }

    public function test_quick_notes_toggle_on_and_off(): void
    {
        [, $terminal] = $this->walkInWithPackage();

        $terminal->call('toggleQuickNote', 'No bleach')
            ->call('toggleQuickNote', 'Hang dry')
            ->assertSet('notes', 'No bleach, Hang dry')
            ->call('toggleQuickNote', 'No bleach')
            ->assertSet('notes', 'Hang dry')
            ->call('toggleQuickNote', 'Not a chip')
            ->assertSet('notes', 'Hang dry');
    }

    public function test_add_from_search_prefills_the_new_customer_pop_up(): void
    {
        Livewire::test('laundry-terminal')
            ->set('customerSearch', '7012345')
            ->assertSee('as a new customer')
            ->call('addCustomerFromSearch')
            ->assertSet('showNewCustomerForm', true)
            ->assertSet('newCustomerPhone', '7012345')
            ->assertSet('newCustomerName', '');

        Livewire::test('laundry-terminal')
            ->set('customerSearch', 'Fatou')
            ->call('addCustomerFromSearch')
            ->assertSet('newCustomerName', 'Fatou');
    }

    public function test_walk_in_card_is_refused_while_owing(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => $customer->id,
            'order_source' => 'walk_in',
            'subtotal' => 100,
        ]);
        $this->assertGreaterThan(0, $order->fresh()->balanceDue());

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('startWalkIn')
            ->assertSet('forceWalkIn', false)
            ->assertSee('Settle the balance first');
    }

    public function test_services_and_packages_lists_both_kinds(): void
    {
        LaundryPackage::factory()->create(['name' => 'Wash & Iron', 'base_price' => 400]);
        SubscriptionPackage::factory()->create(['name' => 'Family Plan', 'monthly_price' => 900]);

        $this->get(route('orders.create'))
            ->assertOk()
            ->assertSee('data-services-button', false)
            ->assertSee('data-services-modal', false)
            ->assertSee('Wash &amp; Iron', false)
            ->assertSee('Family Plan');
    }
}
