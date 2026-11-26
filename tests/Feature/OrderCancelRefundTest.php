<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cancelling an order that has money on it must give the money back --
 * refund in cash or store credit, staff's choice -- never keep it silently.
 */
class OrderCancelRefundTest extends TestCase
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

    protected function order(float $total = 200, ?Customer $customer = null): Order
    {
        return Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => ($customer ?? Customer::factory()->create())->id,
            'order_source' => 'walk_in',
            'subtotal' => $total,
        ])->fresh();
    }

    protected function pay(Order $order, float $amount, float $credit = 0): void
    {
        $this->post(route('orders.payments.record', $order), ['amount' => $amount, 'credit_applied' => $credit, 'method' => 'cash'])
            ->assertSessionHasNoErrors();
    }

    public function test_an_unpaid_order_cancels_without_any_refund_question(): void
    {
        $order = $this->order();

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Changed mind'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_a_paid_order_is_not_cancelled_until_staff_choose_cash_or_store_credit(): void
    {
        $order = $this->order();
        $this->pay($order, 200);

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Changed mind'])
            ->assertSessionHasErrors('refund_method');

        $this->assertNotSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_cancelling_with_a_cash_refund_refunds_the_payment(): void
    {
        $order = $this->order();
        $this->pay($order, 150);

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Changed mind', 'refund_method' => 'cash'])
            ->assertSessionHas('status', 'Order cancelled. GMD 150.00 to hand back in cash.');

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame(0.0, $order->amountPaid());
        $this->assertEquals(150, $order->payments()->first()->refunds()->sum('amount'));
        $this->assertEquals(0, $order->customer->fresh()->store_credit_balance);
    }

    public function test_cancelling_with_store_credit_adds_it_to_the_customer(): void
    {
        $order = $this->order();
        $this->pay($order, 200);

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Changed mind', 'refund_method' => 'store_credit'])
            ->assertSessionHas('status', 'Order cancelled. GMD 200.00 added to store credit.');

        $this->assertEquals(200, $order->customer->fresh()->store_credit_balance);
        $this->assertDatabaseHas('credit_transactions', ['customer_id' => $order->customer_id, 'type' => 'credit', 'amount' => 200, 'reference_type' => 'order', 'reference_id' => $order->id]);
    }

    public function test_the_part_paid_with_store_credit_always_goes_back_as_store_credit(): void
    {
        $customer = Customer::factory()->create();
        $customer->creditTransactions()->create(['type' => 'credit', 'amount' => 50, 'created_by' => $this->admin->id]);
        $order = $this->order(200, $customer);
        $this->pay($order, 150, credit: 50); // 50 credit + 150 cash

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'Changed mind', 'refund_method' => 'cash'])
            ->assertSessionHas('status', 'Order cancelled. GMD 150.00 to hand back in cash; GMD 50.00 added to store credit.');

        $this->assertEquals(50, $customer->fresh()->store_credit_balance);
    }

    public function test_an_invalid_refund_choice_is_refused(): void
    {
        $order = $this->order();
        $this->pay($order, 100);

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'x', 'refund_method' => 'bitcoin'])
            ->assertSessionHasErrors('refund_method');
    }

    public function test_the_order_page_asks_how_to_return_the_money(): void
    {
        $order = $this->order();
        $this->pay($order, 120);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('GMD 120.00 has been paid. How should it go back?')
            ->assertSee('Refund in cash')
            ->assertSee('Add to their store credit');
    }
}
