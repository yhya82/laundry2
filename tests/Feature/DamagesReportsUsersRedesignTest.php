<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
use App\Models\LoginEvent;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DamagesReportsUsersRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Aminata Admin']);
        $this->admin->syncRoles(['Admin']);
        $this->actingAs($this->admin);
    }

    private function damage(string $customer, string $item, string $status = 'pending_review'): DamageRecord
    {
        $order = Order::create([
            'order_number' => 'DR-'.uniqid(),
            'customer_id' => Customer::factory()->create(['full_name' => $customer])->id,
            'order_source' => 'walk_in',
            'subtotal' => 500,
        ]);

        $record = $order->damageRecords()->create([
            'damage_type_id' => DamageType::factory()->create()->id,
            'reported_by' => $this->admin->id,
            'item_description' => $item,
        ]);

        if ($status !== 'pending_review') {
            $record->status = $status;
            $record->save();
        }

        return $record->fresh();
    }

    public function test_damages_list_has_summary_status_tiles_search_and_next_steps(): void
    {
        $this->damage('Fatou Jallow', 'White kaftan');
        $this->damage('Awa Touray', 'Bed sheet', 'approved');

        $this->get(route('damage.index'))
            ->assertOk()
            ->assertSee('data-damage-summary', false)
            ->assertSee('Needs a decision')
            ->assertSee('data-tile="pending_review"', false)
            ->assertSee('data-tile="resolved"', false)
            ->assertSee('data-damage-search', false)
            ->assertSee('Review')
            ->assertSee('Record payout');

        $this->get(route('damage.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee('Bed sheet')
            ->assertDontSee('White kaftan')
            ->assertSee('Showing <strong class="text-ink">Approved</strong>', false);

        $this->get(route('damage.index', ['q' => 'Fatou']))
            ->assertOk()
            ->assertSee('White kaftan')
            ->assertDontSee('Bed sheet');

        $this->get(route('damage.index', ['sort' => 'customer']))
            ->assertOk()
            ->assertSeeInOrder(['Awa Touray', 'Fatou Jallow']);
    }

    public function test_damage_page_shows_steps_and_the_right_next_action(): void
    {
        $pending = $this->damage('Fatou Jallow', 'White kaftan');

        $this->get(route('damage.show', $pending))
            ->assertOk()
            ->assertSee('data-damage-steps', false)
            ->assertSee('Start investigating')
            ->assertSee('data-damage-decide', false)
            ->assertDontSee('data-damage-payout', false);

        $approved = $this->damage('Awa Touray', 'Bed sheet', 'approved');

        $this->get(route('damage.show', $approved))
            ->assertOk()
            ->assertSee('data-damage-payout', false)
            ->assertSee('Store credit')
            ->assertDontSee('data-damage-decide', false);
    }

    public function test_the_report_damage_panel_uses_type_cards(): void
    {
        $order = $this->damage('Fatou Jallow', 'White kaftan')->order;

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('data-damage-types', false)
            ->assertSee('What kind of damage?');
    }

    public function test_reports_page_shows_money_in_out_and_left_over(): void
    {
        $this->get(route('reports.index', ['period' => 'month']))
            ->assertOk()
            ->assertSee('data-report-summary', false)
            ->assertSee('Money in')
            ->assertSee('Left over')
            ->assertSee('data-report-damage', false)
            ->assertSee(route('damage.index', ['status' => 'approved']), false)
            ->assertSee('Showing <strong class="text-ink">This month</strong>', false);
    }

    public function test_users_list_filters_by_tile_and_search_and_shows_last_sign_in(): void
    {
        $active = User::factory()->create(['name' => 'Binta Sanneh']);
        $active->syncRoles(['Laundry']);
        $inactive = User::factory()->create(['name' => 'Kaddy Faal', 'is_active' => false]);
        LoginEvent::record('login', ['user_id' => $active->id, 'email' => $active->email]);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('data-user-tiles', false)
            ->assertSee('data-tile="inactive"', false)
            ->assertSee('data-tile="Laundry"', false)
            ->assertSee('Last signed in')
            ->assertSee('id="permissions"', false)
            ->assertDontSee('Laundries')
            ->assertSee('data-user-create-form', false)
            ->assertSee('data-role-cards', false)
            ->assertSee('data-user-preview', false)
            ->assertSee('data-user-edit-form', false)
            ->assertSee('>+220</span>', false)
            ->assertSee('Save changes');

        $this->get(route('users.show', $active))
            ->assertOk()
            ->assertSee('data-user-header', false)
            ->assertSee('data-user-details', false)
            ->assertSee('data-user-security', false)
            ->assertSee('Sign-in &amp; security', false)
            ->assertSee('data-user-roles', false)
            ->assertSee('data-user-activity', false);

        $this->get(route('users.index', ['tile' => 'inactive']))
            ->assertOk()
            ->assertSee('Kaddy Faal')
            ->assertDontSee('Binta Sanneh');

        $this->get(route('users.index', ['tile' => 'Laundry']))
            ->assertOk()
            ->assertSee('Binta Sanneh')
            ->assertDontSee('Kaddy Faal');

        $this->get(route('users.index', ['q' => 'Binta']))
            ->assertOk()
            ->assertSee('Binta Sanneh')
            ->assertDontSee('Kaddy Faal');
    }
}
