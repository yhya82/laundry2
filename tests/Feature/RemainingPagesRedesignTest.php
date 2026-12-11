<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Support\CollectionScheduler;
use Carbon\Carbon;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class RemainingPagesRedesignTest extends TestCase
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

        Carbon::setTestNow('2026-12-10 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function makeSubscription(): Subscription
    {
        $customer = Customer::factory()->subscription()->create(['full_name' => 'Awa Touray']);
        $package = SubscriptionPackage::factory()->create(['name' => 'Family', 'monthly_price' => 1500]);

        $subscription = Subscription::create([
            'customer_id' => $customer->id,
            'subscription_package_id' => $package->id,
            'status' => 'active',
            'start_date' => now()->toDateString(),
            'collections_per_month' => 4,
            'collection_type' => 'scheduled',
            'max_clothes_per_cycle' => 40,
        ]);

        CollectionScheduler::scheduleFirstCycle($subscription);

        return $subscription->fresh();
    }

    public function test_subscription_pop_ups_use_the_two_panel_dialog_with_the_same_fields(): void
    {
        $subscription = $this->makeSubscription();

        $this->get(route('subscriptions.show', $subscription))
            ->assertOk()
            ->assertSee('data-subscription-dialog="edit-subscription-'.$subscription->id.'"', false)
            ->assertSee('Edit subscription')
            ->assertSee('Before first pickup')
            ->assertSee('Set dates')
            ->assertSee('Visit bundle')
            ->assertSee('data-package-card="'.$subscription->subscription_package_id.'"', false)
            ->assertSee('name="subscription_package_id"', false)
            ->assertSee('name="collections_per_month"', false)
            ->assertSee('name="max_clothes_per_cycle"', false)
            ->assertSee('name="_editing_subscription_id"', false)
            ->assertDontSee('Non-scheduled');
    }

    public function test_renew_pop_up_keeps_its_panel_name_and_hidden_field(): void
    {
        $subscription = $this->makeSubscription();

        $this->withViewErrors([])->blade('<x-renew-cycle-modal :subscription="$s" :packages="$p" />', [
            's' => $subscription,
            'p' => SubscriptionPackage::all(),
        ])
            ->assertSee('data-subscription-dialog="renew-cycle-'.$subscription->id.'"', false)
            ->assertSee('Renew subscription')
            ->assertSee('New cycle from today')
            ->assertSee('name="renew_subscription_id"', false)
            ->assertSee(route('subscriptions.renew', $subscription), false);
    }

    public function test_new_subscription_page_is_gone_and_start_order_opens_the_pop_up(): void
    {
        $this->assertFalse(Route::has('subscriptions.create'));

        $response = $this->post(route('customers.store'), [
            'full_name' => 'Fatou Ceesay',
            'phone' => '835190198',
            'customer_type' => 'subscription',
            'start_order' => '1',
        ]);

        $customer = Customer::where('full_name', 'Fatou Ceesay')->firstOrFail();
        $response->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('open_panel', 'new-subscription');

        $this->withSession(['open_panel' => 'new-subscription'])
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('data-subscription-dialog="new-subscription"', false)
            ->assertSee('open: true', false);
    }

    public function test_receipt_page_has_the_navy_toolbar_and_keeps_the_print_count_hook(): void
    {
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => 80]);

        Livewire::test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $package->id)
            ->call('addPackage')
            ->set('paymentTiming', 'pay_on_pickup')
            ->call('submitOrder');

        $order = Order::where('customer_id', $customer->id)->firstOrFail();
        $order->receipt->update(['reprint_count' => 2]);

        $this->get(route('orders.receipt', $order))
            ->assertOk()
            ->assertSee('data-receipt-toolbar', false)
            ->assertSee('Back to order')
            ->assertSee('Printed 2', false)
            ->assertSee('receipt\/printed', false);
    }

    public function test_error_pages_use_the_card_look(): void
    {
        $this->get('/no-such-page-here')
            ->assertNotFound()
            ->assertSee('data-error-card', false)
            ->assertSee('Page not found')
            ->assertSee('Go to dashboard');

        $this->actingAs(User::factory()->create()->assignRole('Laundry'))
            ->get('/reports')
            ->assertForbidden()
            ->assertSee('No access');
    }
}
