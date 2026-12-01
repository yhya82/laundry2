<?php

namespace Tests\Feature;

use App\Models\Customer;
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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Renew in the Terminal opens the SAME slide-over as a new subscription
 * (renew mode, pre-filled), renews without a page reload through the shared
 * SubscriptionRenewalService, then goes straight into recording the new
 * cycle's first visit.
 */
class TerminalRenewTest extends TestCase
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

    /** An active subscription whose (only) cycle is finished and paid -- ready to renew. */
    protected function finishedSubscription(): Subscription
    {
        $customer = Customer::factory()->subscription()->create();
        $package = SubscriptionPackage::factory()->create(['name' => 'Family', 'monthly_price' => 900, 'collections_per_month' => 2, 'max_clothes_per_cycle' => 60]);
        $subscription = Subscription::create([
            'customer_id' => $customer->id, 'subscription_package_id' => $package->id, 'status' => 'active',
            'start_date' => now()->toDateString(), 'collections_per_month' => 2, 'collection_type' => 'non_scheduled', 'max_clothes_per_cycle' => 60,
        ]);
        CollectionScheduler::scheduleFirstCycle($subscription);
        $cycle = $subscription->fresh()->currentCycle();
        $cycle->collections()->update(['status' => 'collected', 'collected_at' => now()]);
        Payment::create(['subscription_id' => $subscription->id, 'subscription_cycle_id' => $cycle->id, 'amount' => 900, 'method' => 'cash', 'received_by' => $this->admin->id]);

        return $subscription->fresh();
    }

    public function test_renew_opens_the_subscription_slide_over_pre_filled(): void
    {
        $subscription = $this->finishedSubscription();

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->assertSee('data-renew-button', false)
            ->call('openRenewal')
            ->assertSet('renewingSubscriptionId', $subscription->id)
            ->assertSee('Renew Subscription')
            ->assertSee('data-current-plan', false)
            ->assertSee('★ Current plan')
            ->assertSee('Renew subscription')
            ->assertSet('planPackageId', (string) $subscription->subscription_package_id)
            ->assertSet('planCollectionsPerMonth', 2)
            ->assertSet('planMaxClothesPerCycle', 60)
            ->assertSet('planCollectionType', 'non_scheduled');
    }

    public function test_renewing_starts_a_new_cycle_and_goes_straight_into_recording_the_visit(): void
    {
        $subscription = $this->finishedSubscription();

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->call('renewSubscription')
            ->assertHasNoErrors()
            ->assertSet('renewingSubscriptionId', null)
            ->assertNotSet('collectionId', null);

        $this->assertSame(2, $subscription->cycles()->count());
        $this->assertTrue($subscription->fresh()->currentCycle()->starts_on->isToday());
    }

    public function test_the_plan_can_be_changed_while_renewing(): void
    {
        $subscription = $this->finishedSubscription();
        $bigger = SubscriptionPackage::factory()->create(['name' => 'Premium', 'monthly_price' => 1500, 'collections_per_month' => 4, 'max_clothes_per_cycle' => 120]);

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->set('planPackageId', (string) $bigger->id)
            ->call('renewSubscription')
            ->assertHasNoErrors();

        $subscription->refresh();
        $this->assertSame($bigger->id, $subscription->subscription_package_id);
        $this->assertSame(4, (int) $subscription->collections_per_month);
    }

    public function test_cancel_closes_the_panel_and_saves_nothing(): void
    {
        $subscription = $this->finishedSubscription();

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->call('closeSubscriptionPanel')
            ->assertSet('renewingSubscriptionId', null)
            ->assertDontSee('Renew Subscription');

        $this->assertSame(1, $subscription->cycles()->count());
    }

    public function test_a_cycle_with_open_visits_cannot_be_renewed(): void
    {
        $customer = Customer::factory()->subscription()->create();
        $subscription = Subscription::create([
            'customer_id' => $customer->id, 'subscription_package_id' => SubscriptionPackage::factory()->create()->id, 'status' => 'active',
            'start_date' => now()->toDateString(), 'collections_per_month' => 2, 'collection_type' => 'non_scheduled', 'max_clothes_per_cycle' => 60,
        ]);
        CollectionScheduler::scheduleFirstCycle($subscription);

        // The panel won't open for a running cycle...
        $terminal = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $customer->id)
            ->call('openRenewal')
            ->assertSet('renewingSubscriptionId', null);

        // ...and even forced, the shared rules refuse it in the panel.
        $terminal->set('renewingSubscriptionId', $subscription->id)
            ->set('planPackageId', (string) $subscription->subscription_package_id)
            ->set('planMaxClothesPerCycle', 60)
            ->call('renewSubscription')
            ->assertHasErrors('plan');

        $this->assertSame(1, $subscription->cycles()->count());
    }

    public function test_a_customer_who_owes_cannot_renew_from_the_terminal(): void
    {
        $subscription = $this->finishedSubscription();
        Order::create([
            'order_number' => Numbering::nextOrderNumber(), 'customer_id' => $subscription->customer_id,
            'order_source' => 'walk_in', 'subtotal' => 100,
        ]);

        Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->assertSet('renewingSubscriptionId', null)
            ->set('renewingSubscriptionId', $subscription->id)
            ->set('planPackageId', (string) $subscription->subscription_package_id)
            ->set('planMaxClothesPerCycle', 60)
            ->call('renewSubscription')
            ->assertHasErrors(['plan' => 'This customer has an outstanding balance. Please settle it before renewing a subscription.']);

        $this->assertSame(1, $subscription->cycles()->count());
    }

    public function test_staff_without_subscriptions_manage_cannot_renew(): void
    {
        $subscription = $this->finishedSubscription();
        $role = Role::create(['name' => 'Till', 'guard_name' => 'web']);
        $role->syncPermissions(['terminal.use', 'customers.view', 'orders.view', 'orders.manage']);
        $till = User::factory()->create();
        $till->syncRoles(['Till']);

        Livewire::actingAs($till)->test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->assertSet('renewingSubscriptionId', null)
            ->set('renewingSubscriptionId', $subscription->id)
            ->call('renewSubscription')
            ->assertForbidden();
    }

    public function test_the_package_cards_are_coloured(): void
    {
        $subscription = $this->finishedSubscription();
        SubscriptionPackage::factory()->create(['name' => 'Second']);

        $html = Livewire::test('laundry-terminal')
            ->call('selectCustomer', $subscription->customer_id)
            ->call('openRenewal')
            ->html();

        $this->assertSame(2, substr_count($html, 'data-package-card'));
        $this->assertMatchesRegularExpression('/text-(sky|violet|emerald|amber|rose|teal)-600/', $html);
        $this->assertStringContainsString('/month', $html);
    }
}
