<?php

namespace Tests\Feature;

use App\Events\PaymentReceived;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Services\CustomerBalanceService;
use App\Support\CollectionScheduler;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The redesigned dashboard: three titled rows (Laundry, At a glance,
 * Customers & Revenue), the Outstanding Balance card with its Collect
 * pop-up, the customer counts and the two-colour revenue chart.
 */
class DashboardRedesignTest extends TestCase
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

    protected function unpaidOrder(Customer $customer, float $price = 200, int $daysAgo = 10, string $status = 'received'): Order
    {
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => $customer->id,
            'order_source' => 'walk_in',
            'subtotal' => $price,
        ]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subDays($daysAgo), 'status' => $status]);

        return $order->fresh();
    }

    protected function unpaidSubscription(float $price = 150, ?Customer $customer = null): Subscription
    {
        $customer ??= Customer::factory()->subscription()->create();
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

    public function test_debtor_totals_match_the_per_customer_balance_rules(): void
    {
        // Part-paid order + a cancelled order (never counts).
        $a = Customer::factory()->create();
        $order = $this->unpaidOrder($a, 300);
        Payment::create(['order_id' => $order->id, 'amount' => 100, 'method' => 'cash']);
        $this->unpaidOrder($a, 999, status: 'cancelled');

        // A refunded payment doesn't count as paid.
        $b = Customer::factory()->create();
        $orderB = $this->unpaidOrder($b, 120);
        $refunded = Payment::create(['order_id' => $orderB->id, 'amount' => 120, 'method' => 'cash']);
        DB::table('payments')->where('id', $refunded->id)->update(['status' => 'refunded']);

        // A cycle part-paid, then part-refunded: the refund is owed again.
        $subscription = $this->unpaidSubscription(150);
        $cycle = $subscription->currentCycle();
        $partial = Payment::create(['subscription_id' => $subscription->id, 'subscription_cycle_id' => $cycle->id, 'amount' => 100, 'method' => 'cash']);
        DB::table('payments')->where('id', $partial->id)->update(['status' => 'partially_refunded']);
        Refund::create(['payment_id' => $partial->id, 'amount' => 30]);

        // Fully paid: not a debtor.
        $paid = Customer::factory()->create();
        $paidOrder = $this->unpaidOrder($paid, 80);
        Payment::create(['order_id' => $paidOrder->id, 'amount' => 80, 'method' => 'cash']);

        $service = app(CustomerBalanceService::class);
        $totals = $service->debtorTotals();

        $this->assertSame([$a->id, $b->id, $subscription->customer_id], $totals->keys()->all(), 'Biggest debt first, paid-up customers left out.');

        foreach ([$a, $b, $subscription->customer, $paid] as $customer) {
            $this->assertSame($service->outstandingTotal($customer), $totals[$customer->id] ?? 0.0, 'Same as outstandingTotal() for '.$customer->full_name);
        }

        $this->assertSame(200.0, $totals[$a->id]);
        $this->assertSame(80.0, $totals[$subscription->customer_id]);
    }

    public function test_the_dashboard_shows_the_three_rows_in_order_with_the_outstanding_card(): void
    {
        $this->unpaidOrder(Customer::factory()->create(), 250);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Laundry', 'Laundry Queue', 'Outstanding Balance', 'At a glance', 'Active Subs', 'Customers &amp; Revenue', 'Revenue —'], false)
            ->assertSee('data-outstanding-card', false)
            ->assertSee('GMD 250')
            ->assertSee('owed by 1 customer')
            ->assertSee('data-collect-button', false)
            ->assertSee('Subscription fees');
    }

    public function test_the_collect_list_shows_five_biggest_debtors_and_filters_by_search(): void
    {
        foreach (range(1, 7) as $i) {
            $this->unpaidOrder(Customer::factory()->create(['full_name' => 'Debtor '.$i]), 100 * $i);
        }

        $component = Livewire::test('dashboard-collect')
            ->call('openModal')
            ->assertSet('open', true)
            ->assertSee('Owe the most · 5 of 7')
            ->assertSeeInOrder(['Debtor 7', 'Debtor 6', 'Debtor 5', 'Debtor 4', 'Debtor 3'])
            ->assertDontSee('Debtor 2')
            ->assertSee('Go to all customers');

        $this->assertCount(5, $component->get('matches'));

        $component->set('search', 'Debtor 2')->assertSee('Debtor 2')->assertDontSee('Debtor 7');
        $component->set('search', 'nobody')->assertSee('No one who owes matches');
    }

    public function test_cash_can_be_more_than_owed_and_shows_change(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Cash Payer']);
        $order = $this->unpaidOrder($customer, 200);

        Livewire::test('dashboard-collect')
            ->call('openModal')
            ->call('pick', $customer->id)
            ->assertSee('Take payment')
            ->assertSee('GMD 200.00')
            ->set('amount', '500')
            ->assertSee('Change: GMD 300.00')
            ->call('record')
            ->assertHasNoErrors()
            ->assertSet('done.paid', 200.0)
            ->assertSet('done.change', 300.0)
            ->assertSee('GMD 200.00 recorded')
            ->assertSee('all paid up');

        $this->assertSame(0.0, $order->fresh()->balanceDue());
        $this->assertSame(200.0, (float) Payment::sum('amount'));
    }

    public function test_wave_pays_the_whole_balance_only_once_confirmed(): void
    {
        $subscription = $this->unpaidSubscription(150);
        $customer = $subscription->customer;
        $order = $this->unpaidOrder($customer, 100, daysAgo: 5);

        $component = Livewire::test('dashboard-collect')
            ->call('openModal')
            ->call('pick', $customer->id)
            ->set('method', 'wave')
            ->assertSee('Check this to confirm payment')
            ->assertDontSee('2. Amount received')
            ->call('record')
            ->assertHasErrors(['confirmed' => 'accepted']);

        $this->assertSame(0, Payment::count());

        $component->set('confirmed', true)->call('record')->assertHasNoErrors()->assertSet('done.paid', 250.0);

        $this->assertSame(0.0, $order->fresh()->balanceDue());
        $this->assertSame(0.0, $subscription->currentCycle()->balanceDue());
        $this->assertSame(2, Payment::where('method', 'wave')->count(), 'Oldest first, one payment per debt.');
    }

    public function test_a_part_payment_leaves_the_rest_owed_and_other_cannot_overpay(): void
    {
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 200);

        Livewire::test('dashboard-collect')
            ->call('openModal')
            ->call('pick', $customer->id)
            ->set('method', 'other')
            ->set('methodNote', 'Bank transfer')
            ->set('amount', '250')
            ->call('record')
            ->assertHasErrors('amount')
            ->set('amount', '50')
            ->call('record')
            ->assertHasNoErrors()
            ->assertSee('GMD 150.00 still owed');

        $this->assertSame(150.0, app(CustomerBalanceService::class)->outstandingTotal($customer));
    }

    public function test_staff_who_cannot_take_payments_see_the_total_but_no_collect(): void
    {
        $role = Role::create(['name' => 'Viewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['payments.view']);
        $viewer = User::factory()->create();
        $viewer->syncRoles(['Viewer']);
        $customer = Customer::factory()->create();
        $this->unpaidOrder($customer, 90);

        $this->actingAs($viewer);

        Livewire::test('dashboard-collect')
            ->assertSee('GMD 90')
            ->assertDontSee('data-collect-button', false)
            ->assertSee('Ask a manager')
            ->call('openModal')
            ->assertSet('open', false)
            ->call('pick', $customer->id)
            ->assertSet('customerId', null);
    }

    public function test_the_revenue_chart_splits_orders_and_subscription_fees(): void
    {
        $order = $this->unpaidOrder(Customer::factory()->create(), 300);
        Payment::create(['order_id' => $order->id, 'amount' => 300, 'method' => 'cash']);
        $subscription = $this->unpaidSubscription(150);
        Payment::create(['subscription_id' => $subscription->id, 'subscription_cycle_id' => $subscription->currentCycle()->id, 'amount' => 150, 'method' => 'cash']);

        $this->get('/dashboard')
            ->assertOk()
            ->assertViewHas('revenueTrendSeries', function ($series) {
                return $series->sum('orders') === 300.0
                    && $series->sum('subscriptions') === 150.0
                    && $series->sum('total') === 450.0;
            })
            ->assertSee('GMD 300')
            ->assertSee('GMD 150');
    }

    public function test_the_chart_shows_days_months_and_years_and_the_tile_shows_the_latest_point(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(12, 0)); // a Wednesday

        $pay = function (float $amount, $when) {
            $order = $this->unpaidOrder(Customer::factory()->create(), $amount);
            $payment = Payment::create(['order_id' => $order->id, 'amount' => $amount, 'method' => 'cash']);
            DB::table('payments')->where('id', $payment->id)->update(['created_at' => $when]);
        };
        $pay(300, now());                    // today
        $pay(40, now()->subDays(2));         // Monday, this week
        $pay(25, now()->subMonths(3));       // September
        $pay(50, now()->subYears(2));        // 2024

        $response = $this->get('/dashboard')
            ->assertOk()
            ->assertViewHas('revenueTrendPeriod', 'day')
            ->assertSee('data-revenue-tile', false)
            ->assertDontSee("period = 'all'", false)
            ->assertSee('Last 7 Days');

        $byPeriod = $response->viewData('revenueSeriesByPeriod');
        $this->assertSame(['day', 'month', 'year'], $byPeriod->keys()->all());

        // Day: the last 7 days by name, ending today.
        $this->assertSame(['Thu', 'Fri', 'Sat', 'Sun', 'Mon', 'Tue', 'Wed'], $byPeriod['day']->pluck('label')->all());
        $this->assertSame(40.0, $byPeriod['day'][4]['total'], 'Monday.');

        // Month: Jan..this month. Year: first payment's year..this year.
        $this->assertSame('Jan', $byPeriod['month']->first()['label']);
        $this->assertSame('Dec', $byPeriod['month']->last()['label']);
        $this->assertSame(25.0, $byPeriod['month'][8]['total']);
        $this->assertSame(['2024', '2025', '2026'], $byPeriod['year']->pluck('label')->all());
        $this->assertSame(50.0, $byPeriod['year']->first()['total']);

        // The tile shows each series' LAST point, which equals the existing
        // today / this month / this year figures.
        $this->assertSame((float) $response->viewData('todayRevenue'), $byPeriod['day']->last()['total']);
        $this->assertSame((float) $response->viewData('monthRevenue'), $byPeriod['month']->last()['total']);
        $this->assertSame((float) $response->viewData('yearRevenue'), $byPeriod['year']->last()['total']);
        $this->assertSame(340.0, $byPeriod['month']->last()['total']);

        // ?period still picks where it opens; the old "all" now means Year.
        $this->get('/dashboard?period=month')->assertViewHas('revenueTrendPeriod', 'month');
        $this->get('/dashboard?period=all')->assertViewHas('revenueTrendPeriod', 'year');
    }

    public function test_a_live_payment_says_which_revenue_line_it_belongs_to(): void
    {
        $order = $this->unpaidOrder(Customer::factory()->create(), 100);
        $orderPayment = Payment::create(['order_id' => $order->id, 'amount' => 100, 'method' => 'cash']);
        $subscription = $this->unpaidSubscription(150);
        $cyclePayment = Payment::create(['subscription_id' => $subscription->id, 'subscription_cycle_id' => $subscription->currentCycle()->id, 'amount' => 150, 'method' => 'cash']);

        $this->assertSame('orders', (new PaymentReceived($orderPayment))->broadcastWith()['kind']);
        $this->assertSame('subscriptions', (new PaymentReceived($cyclePayment))->broadcastWith()['kind']);
    }

    public function test_the_welcome_card_greets_by_time_of_day_with_role_date_and_quick_actions(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(14, 30));
        $this->admin->update(['name' => 'System Admin']);
        foreach (range(1, 3) as $i) {
            // Orders move one stage at a time (a DB trigger enforces it).
            $order = $this->unpaidOrder(Customer::factory()->create(), 0, daysAgo: 0);
            DB::table('orders')->where('id', $order->id)->update(['status' => 'wash']);
            DB::table('orders')->where('id', $order->id)->update(['status' => 'completed']);
        }

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('data-welcome-card', false)
            ->assertSee('Good afternoon, System Admin')
            ->assertSee('Admin')
            ->assertSee('Wednesday, 9 December 2026')
            ->assertSee('3</strong> orders ready to hand over', false)
            ->assertSee('New order')
            ->assertSee('data-welcome-collect', false);

        $this->travelTo(now()->setTime(8, 0));
        $this->get('/dashboard')->assertSee('Good morning, System Admin');
        $this->travelTo(now()->setTime(19, 0));
        $this->get('/dashboard')->assertSee('Good evening, System Admin');

        // Its Collect button opens the Outstanding Balance pop-up.
        Livewire::test('dashboard-collect')->dispatch('open-collect')->assertSet('open', true);
    }

    public function test_every_page_has_the_same_navy_top_bar(): void
    {
        foreach (['/dashboard', route('customers.index'), route('orders.index'), route('orders.create'), route('settings.index')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('<header class="h-16 flex-none bg-[#0b1e3f] text-white', false)
                ->assertSee('data-navy-bar', false);
        }

        // The dashboard has no Terminal button in the bar: "New order" in the
        // welcome card is the one way to the Terminal there.
        $this->get('/dashboard')
            ->assertDontSee('title="Open the Laundry Terminal"', false)
            ->assertSee('New order');
    }

    public function test_customer_counts_and_the_type_filter_on_the_customers_list(): void
    {
        Customer::factory()->count(2)->create(['full_name' => 'Walker']);
        $this->unpaidSubscription(100, Customer::factory()->subscription()->create(['full_name' => 'Subby']));
        Customer::factory()->subscription()->create(['full_name' => 'Lapsed']);

        $this->get('/dashboard')
            ->assertViewHas('newCustomersThisMonth', 4)
            ->assertViewHas('subscribersOnActivePlan', 1)
            ->assertSee('+4 new this month')
            ->assertSee('1 of 2 on an active plan');

        $this->get(route('customers.index', ['type' => 'subscription']))
            ->assertOk()
            ->assertSee('Subby')
            ->assertSee('Lapsed')
            ->assertDontSee('Walker')
            ->assertSee('Showing subscription customers only');
    }
}
