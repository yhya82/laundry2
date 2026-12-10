<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The redesigned orders list: status tiles that filter, the Unpaid tile,
 * the Sort menu and the Record payment panel.
 */
class OrdersListRedesignTest extends TestCase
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

    protected function order(string $name, float $price, array $statuses = [], int $minutesAgo = 0): Order
    {
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => Customer::factory()->create(['full_name' => $name])->id,
            'order_source' => 'walk_in',
            'subtotal' => $price,
        ]);

        // One step at a time -- the DB trigger only allows the next stage.
        foreach ($statuses as $status) {
            DB::table('orders')->where('id', $order->id)->update(['status' => $status]);
        }
        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subMinutes($minutesAgo)]);

        return $order->fresh();
    }

    public function test_the_tiles_count_each_status_and_what_is_unpaid(): void
    {
        $this->order('Ada Received', 100);
        $washing = $this->order('Ben Washing', 300, ['wash']);
        $ready = $this->order('Cy Ready', 50, ['wash', 'completed']);
        Payment::create(['order_id' => $ready->id, 'amount' => 50, 'method' => 'cash']);
        Payment::create(['order_id' => $washing->id, 'amount' => 100, 'method' => 'cash']);

        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('data-order-tiles', false)
            ->assertSeeInOrder(['All orders', '3', 'Received', '1', 'In wash', '1', 'Ready', '1', 'Collected', '0', 'Cancelled', '0', 'Unpaid', '2', 'GMD 300.00 due'])
            ->assertSee('Partly paid')
            ->assertSee('GMD 200.00 due')
            ->assertSee('data-row-pay', false);
    }

    public function test_a_tile_filters_the_list_and_clicking_it_again_shows_all(): void
    {
        $this->order('Ada Received', 100);
        $this->order('Ben Washing', 300, ['wash']);

        Livewire::test('orders-index')
            ->call('pickTile', 'wash')
            ->assertSet('status', 'wash')
            ->assertSee('Ben Washing')
            ->assertDontSee('Ada Received')
            ->assertSee('Showing')
            ->call('pickTile', 'wash')
            ->assertSet('status', null)
            ->assertSee('Ada Received');
    }

    public function test_the_unpaid_tile_shows_only_orders_that_owe(): void
    {
        $paid = $this->order('Paid Person', 80);
        Payment::create(['order_id' => $paid->id, 'amount' => 80, 'method' => 'cash']);
        $this->order('Owing Person', 120);
        $this->order('Cancelled Person', 500, ['cancelled']);

        Livewire::test('orders-index')
            ->call('pickTile', 'unpaid')
            ->assertSee('Owing Person')
            ->assertDontSee('Paid Person')
            ->assertDontSee('Cancelled Person');
    }

    public function test_an_unknown_tile_shows_everything(): void
    {
        Livewire::test('orders-index')
            ->call('pickTile', 'nonsense')
            ->assertSet('status', null);
    }

    public function test_most_due_sorts_the_biggest_debt_first(): void
    {
        $this->order('Small Debt', 50, minutesAgo: 1);
        $this->order('Big Debt', 900, minutesAgo: 30);

        Livewire::test('orders-index')
            ->set('sort', 'due')
            ->assertSeeInOrder(['Big Debt', 'Small Debt']);

        Livewire::test('orders-index')
            ->set('sort', 'newest')
            ->assertSeeInOrder(['Small Debt', 'Big Debt']);
    }

    public function test_the_pay_panel_shows_the_money_and_records_a_payment(): void
    {
        $order = $this->order('Ben Washing', 300, ['wash']);
        Payment::create(['order_id' => $order->id, 'amount' => 100, 'method' => 'cash']);

        $this->get(route('orders.index'))
            ->assertSee('data-pay-panel', false)
            ->assertSee('Paid so far')
            ->assertSee('Full balance · 200.00');

        $this->from(route('orders.index'))
            ->post(route('orders.payments.record', $order), ['order_id' => $order->id, 'amount' => 200, 'method' => 'wave'])
            ->assertRedirect(route('orders.index'));

        $this->assertSame(0.0, $order->fresh()->combinedBalanceDue());
    }

    public function test_a_viewer_without_payments_sees_no_pay_button(): void
    {
        $this->order('Owing Person', 120);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('orders.view');

        $this->actingAs($viewer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Owing Person')
            ->assertDontSee('data-row-pay', false)
            ->assertDontSee('data-pay-panel', false);
    }
}
