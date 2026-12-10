<?php

namespace Tests\Feature;

use App\Models\ClothingItem;
use App\Models\Customer;
use App\Models\DamageType;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\OrderClothesLine;
use App\Models\OrderPackageLine;
use App\Models\Payment;
use App\Models\User;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The redesigned order page: header with the next step, money tiles,
 * Work and Items & money rows, and the restyled panels.
 */
class OrderProfileRedesignTest extends TestCase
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

    protected function order(float $price = 300, array $statuses = []): Order
    {
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => Customer::factory()->create(['full_name' => 'Ousman Sowe'])->id,
            'order_source' => 'walk_in',
            'subtotal' => $price,
        ]);
        foreach ($statuses as $status) {
            DB::table('orders')->where('id', $order->id)->update(['status' => $status]);
        }

        return $order->fresh();
    }

    public function test_the_header_shows_the_order_and_the_next_step(): void
    {
        $order = $this->order();

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('data-order-header', false)
            ->assertSee($order->order_number)
            ->assertSee('Walk-in order')
            ->assertSee('Start wash →')
            ->assertSee('data-header-pay', false);
    }

    public function test_the_tiles_show_total_paid_and_due(): void
    {
        $order = $this->order(300);
        Payment::create(['order_id' => $order->id, 'amount' => 100, 'method' => 'wave']);

        $this->get(route('orders.show', $order))
            ->assertSeeInOrder(['data-order-tiles', 'Order total', 'GMD 300.00', 'Paid so far', 'GMD 100.00', 'Balance due', 'GMD 200.00'], false)
            ->assertSee('must be paid before pickup');
    }

    public function test_a_paid_order_reads_paid_in_full_and_has_no_pay_button(): void
    {
        $order = $this->order(80);
        Payment::create(['order_id' => $order->id, 'amount' => 80, 'method' => 'cash']);

        $this->get(route('orders.show', $order))
            ->assertSee('Paid in full')
            ->assertDontSee('data-header-pay', false);
    }

    public function test_a_washing_order_offers_mark_as_ready(): void
    {
        $order = $this->order(statuses: ['wash']);

        $this->get(route('orders.show', $order))
            ->assertSee('Mark as ready →')
            ->assertSee('In wash');
    }

    public function test_a_ready_order_opens_record_collection(): void
    {
        $order = $this->order(statuses: ['wash', 'completed']);

        $this->get(route('orders.show', $order))
            ->assertSee('Record collection →')
            ->assertSee('data-collected-by', false)
            ->assertSee('The customer')
            ->assertSee('Someone else')
            ->assertSee('Ready — waiting for the customer.');
    }

    public function test_the_rows_and_cards_are_all_there(): void
    {
        $order = $this->order();

        $this->get(route('orders.show', $order))
            ->assertSeeInOrder(['data-order-progress', 'data-row-work', 'data-card-handling', 'data-card-details', 'data-card-collection', 'data-card-damage', 'data-row-money', 'data-card-items', 'data-card-payments'], false)
            ->assertSee('The machine is picked when the wash starts.')
            ->assertSee('Cancel order')
            ->assertSee('Report damage');
    }

    public function test_moving_to_the_next_stage_plays_the_dots_join_animation_there(): void
    {
        $order = $this->order(statuses: ['wash']);

        $this->from(route('orders.show', $order))
            ->post(route('orders.advance', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('advanced_to', 'completed');

        $this->withSession(['advanced_to' => 'completed'])
            ->get(route('orders.show', $order))
            ->assertSee('data-stage-join', false)
            ->assertSee("this.join('completed')", false);

        // A plain visit doesn't play it.
        $this->get(route('orders.show', $order))->assertDontSee("this.join('completed')", false);
    }

    /** An order with one package line holding the given clothes (name => quantity). */
    protected function orderWithClothes(array $clothes): Order
    {
        $order = $this->order();
        $package = LaundryPackage::factory()->create();
        $line = OrderPackageLine::create([
            'order_id' => $order->id,
            'laundry_package_id' => $package->id,
            'package_name_snapshot' => 'Wash & Iron',
            'package_price_snapshot' => 300,
            'quantity' => 1,
        ]);
        foreach ($clothes as $name => $qty) {
            OrderClothesLine::create([
                'order_package_line_id' => $line->id,
                'clothing_item_id' => ClothingItem::factory()->create()->id,
                'item_name_snapshot' => $name,
                'item_price_snapshot' => 0,
                'quantity' => $qty,
            ]);
        }

        return $order->fresh();
    }

    public function test_report_damage_offers_only_the_items_on_the_order(): void
    {
        $order = $this->orderWithClothes(['Kaftan' => 2, 'Shirt' => 1]);

        $this->get(route('orders.show', $order))
            ->assertSee('data-damage-item', false)
            ->assertSee('data-damage-qty', false)
            ->assertSee('Kaftan × 2</option>', false)
            ->assertSee('Shirt × 1</option>', false);
    }

    public function test_the_quantity_cant_go_past_the_pieces_on_the_order(): void
    {
        $order = $this->orderWithClothes(['Kaftan' => 3]);
        $type = DamageType::factory()->create();

        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan', 'quantity' => 4])
            ->assertSessionHasErrors(['quantity' => 'This order only has 3 Kaftan.']);

        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan', 'quantity' => 2])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $order->damageRecords()->first()->quantity);
        $this->assertSame('Kaftan × 2', $order->damageRecords()->first()->itemLabel());

        // 2 of the 3 are reported now, so only 1 more can be.
        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan', 'quantity' => 2])
            ->assertSessionHasErrors(['quantity' => 'Only 1 more Kaftan can be reported on this order (3 in total).']);

        $this->get(route('orders.show', $order))->assertSee('Kaftan × 3 — 1 left to report', false);

        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan'])
            ->assertSessionHasNoErrors();
        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan'])
            ->assertSessionHasErrors(['item_description' => 'All 3 of the Kaftan on this order are already reported.']);
    }

    public function test_a_damage_report_must_name_an_item_on_the_order(): void
    {
        $order = $this->orderWithClothes(['Kaftan' => 2]);
        $type = DamageType::factory()->create();

        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Duvet'])
            ->assertSessionHasErrors(['item_description' => 'Pick one of the items on this order.']);
        $this->assertSame(0, $order->damageRecords()->count());

        $this->post(route('damage.store', $order), ['damage_type_id' => $type->id, 'item_description' => 'Kaftan'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $order->damageRecords()->count());
    }

    public function test_the_wash_icon_is_violet_while_washing(): void
    {
        $order = $this->order(statuses: ['wash']);

        $this->get(route('orders.show', $order))->assertSee('text-violet-600 dark:text-violet-300 ring-[3px] ring-violet-500', false);
    }

    public function test_a_viewer_sees_no_action_buttons(): void
    {
        $order = $this->order();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('orders.view');

        $this->actingAs($viewer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('data-next-step', false)
            ->assertDontSee('data-header-pay', false)
            ->assertDontSee('Cancel order');
    }
}
