<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The redesigned customers list (filter tiles, Balance column, per-row
 * Collect, Sort menu) and the New / Edit customer form.
 */
class CustomerListRedesignTest extends TestCase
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

    protected function owe(Customer $customer, float $price): Order
    {
        return Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => $customer->id,
            'order_source' => 'walk_in',
            'subtotal' => $price,
        ]);
    }

    public function test_the_tiles_count_customers_and_who_owes(): void
    {
        $small = Customer::factory()->create(['full_name' => 'Small Debtor']);
        $big = Customer::factory()->create(['full_name' => 'Big Debtor']);
        Customer::factory()->subscription()->create(['full_name' => 'Paid Up']);
        $this->owe($small, 100);
        $this->owe($big, 400);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-customer-tiles', false)
            ->assertSeeInOrder(['All customers', '3', 'Walk-in', '2', 'Subscription', '1', 'Owe money', '2', 'GMD 500.00 in total'])
            ->assertSee('GMD 400.00')
            ->assertSee('data-row-collect', false);
    }

    public function test_the_owe_money_tile_filters_and_owes_most_sorts_by_debt(): void
    {
        $small = Customer::factory()->create(['full_name' => 'Aaron Small']);
        $big = Customer::factory()->create(['full_name' => 'Zed Big']);
        Customer::factory()->create(['full_name' => 'Mo Paidup']);
        $this->owe($small, 100);
        $this->owe($big, 400);

        $this->get(route('customers.index', ['type' => 'owes']))
            ->assertSee('Showing customers who owe money only')
            ->assertSee('Aaron Small')
            ->assertSee('Zed Big')
            ->assertDontSee('Mo Paidup');

        // Biggest debt first, then everyone else by name.
        $this->get(route('customers.index', ['sort' => 'owes']))
            ->assertSeeInOrder(['Zed Big', 'Aaron Small', 'Mo Paidup']);
    }

    public function test_row_collect_opens_the_pop_up_on_that_customer(): void
    {
        $customer = Customer::factory()->create();
        $this->owe($customer, 150);

        Livewire::test('dashboard-collect', ['bare' => true])
            ->assertDontSee('Outstanding Balance')
            ->dispatch('open-collect', customerId: $customer->id)
            ->assertSet('open', true)
            ->assertSet('customerId', $customer->id)
            ->assertSee('GMD 150.00');
    }

    public function test_staff_who_cannot_take_payments_get_no_collect_button(): void
    {
        $role = Role::create(['name' => 'Viewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['customers.view']);
        $viewer = User::factory()->create();
        $viewer->syncRoles(['Viewer']);
        $this->owe(Customer::factory()->create(), 90);

        $this->actingAs($viewer)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('GMD 90.00')
            ->assertDontSee('data-row-collect', false)
            ->assertDontSee('data-list-collect', false);
    }

    public function test_the_new_customer_form_has_sections_type_cards_and_start_order(): void
    {
        $this->get(route('customers.index'))
            ->assertSee('Who they are')
            ->assertSee('Service they need')
            ->assertSee('Extra details')
            ->assertSee('Pays for each order')
            ->assertSee('Monthly plan with pickups')
            ->assertSee('name="start_order"', false)
            ->assertSee('Create customer');
    }

    public function test_creating_with_start_order_goes_on_to_an_order(): void
    {
        $this->post(route('customers.store'), [
            'full_name' => 'New Person',
            'phone' => '835190199',
            'customer_type' => 'walk_in',
            'start_order' => '1',
        ])->assertRedirect(route('orders.create', ['customer' => Customer::where('full_name', 'New Person')->value('id')]));
    }

    public function test_the_edit_form_shows_who_and_what_they_owe(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Edit Me']);
        $this->owe($customer, 75);

        $this->get(route('customers.show', $customer))
            ->assertSee('Edit Edit Me')
            ->assertSee('Customer since')
            ->assertSee('Owes <strong class="font-mono">GMD 75.00</strong>', false)
            ->assertSee('Save changes');
    }
}
