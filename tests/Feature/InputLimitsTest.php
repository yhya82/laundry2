<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DamageType;
use App\Models\ExpenseCategory;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\User;
use App\Support\Csv;
use App\Support\DateInput;
use App\Support\Money;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 4 of the security plan: bad input gets a clear message, never a
 * crash (500) or silently wrong data, and exports can't carry spreadsheet
 * formulas.
 */
class InputLimitsTest extends TestCase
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

    // ---- CSV formula injection ----------------------------------------------

    public function test_csv_cells_that_would_run_as_formulas_are_neutralised(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'+1+1", Csv::cell('+1+1'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame("'-cmd", Csv::cell('-cmd'));
        // Ordinary text and real numbers are untouched.
        $this->assertSame('Fatou Jallow', Csv::cell('Fatou Jallow'));
        $this->assertSame('-5.00', Csv::cell('-5.00'));
        $this->assertSame(42, Csv::cell(42));
        $this->assertSame('', Csv::cell(''));
    }

    public function test_the_revenue_export_never_contains_a_live_formula(): void
    {
        $customer = Customer::factory()->create(['full_name' => '=HYPERLINK("http://evil.test","Click")']);
        $order = $this->order(100, $customer);
        $this->post(route('orders.payments.record', $order), ['amount' => 100, 'method' => 'cash']);

        $csv = $this->get('/reports/export/revenue?period=all')->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,)"?=HYPERLINK/m', $csv);
    }

    // ---- Dates in filters ----------------------------------------------------

    public function test_only_real_dates_are_accepted_in_filters(): void
    {
        $this->assertNotNull(DateInput::parse('2026-03-15'));
        foreach (['banana', '2026-02-30', '15/03/2026', '1999-12-31', '2999-01-01', "2026-01-01' OR 1=1", null, ['2026-01-01']] as $bad) {
            $this->assertNull(DateInput::parse($bad), 'accepted: '.json_encode($bad));
        }
    }

    public function test_bad_report_dates_fall_back_with_a_notice_instead_of_crashing(): void
    {
        $this->get('/reports?from=banana')->assertOk()->assertSee('wasn\'t a valid date');
        $this->get('/reports/export/damage?to=nope')->assertOk();

        // From after To is simply swapped.
        $this->get('/reports?from=2026-06-30&to=2026-06-01')
            ->assertOk()
            ->assertSee('value="2026-06-01"', false)
            ->assertSee('value="2026-06-30"', false);
    }

    public function test_bad_dates_in_the_audit_log_and_security_center_do_not_crash(): void
    {
        $this->get(route('audit.index', ['from' => 'banana', 'to' => '2026-13-45']))->assertOk();
        $this->get(route('audit.export', ['from' => 'x']))->assertOk();
        $this->get(route('settings.index', ['tab' => 'security', 'sec_tab' => 'activity', 'ev_from' => 'banana', 'ev_to' => '??']))->assertOk();
    }

    // ---- Money limits ----------------------------------------------------------

    public function test_absurd_amounts_are_refused_with_a_clear_message(): void
    {
        $category = ExpenseCategory::create(['name' => 'Soap']);
        $tooBig = Money::MAX_AMOUNT + 1;

        $this->post('/expenses', ['expense_category_id' => $category->id, 'description' => 'Soap', 'amount' => $tooBig, 'expense_date' => now()->toDateString()])
            ->assertSessionHasErrors(['amount' => Money::maxMessage()]);
        $this->post('/catalog/packages/laundry', ['name' => 'Huge', 'base_price' => $tooBig, 'priority' => 'normal', 'clothes_allowed' => 10])
            ->assertSessionHasErrors(['base_price' => Money::maxMessage()]);

        $order = $this->order();
        $this->post(route('orders.payments.record', $order), ['amount' => '99999999999', 'method' => 'cash'])->assertSessionHasErrors('amount');
    }

    public function test_absurd_clothes_counts_are_refused(): void
    {
        $this->post('/catalog/packages/laundry', ['name' => 'Big', 'base_price' => 100, 'priority' => 'normal', 'clothes_allowed' => 50000])
            ->assertSessionHasErrors('clothes_allowed');
        $this->post('/catalog/packages/subscription', ['name' => 'Big', 'monthly_price' => 100, 'clothes_allowance' => 50000])
            ->assertSessionHasErrors('clothes_allowance');
    }

    public function test_expenses_cannot_be_dated_in_the_future(): void
    {
        $category = ExpenseCategory::create(['name' => 'Soap']);

        $this->post('/expenses', ['expense_category_id' => $category->id, 'description' => 'Soap', 'amount' => 50, 'expense_date' => now()->addWeek()->toDateString()])
            ->assertSessionHasErrors(['expense_date' => 'The expense date can\'t be in the future.']);

        $this->post('/expenses', ['expense_category_id' => $category->id, 'description' => 'Soap', 'amount' => 50, 'expense_date' => now()->toDateString()])
            ->assertSessionHasNoErrors();
    }

    // ---- Text limits -----------------------------------------------------------

    public function test_long_notes_are_refused_instead_of_crashing_the_save(): void
    {
        $this->post('/customers', ['full_name' => 'Big Notes', 'phone' => '835190199', 'customer_type' => 'walk_in', 'notes' => str_repeat('x', 2001)])
            ->assertSessionHasErrors('notes');

        $type = DamageType::factory()->create();
        $this->post(route('damage.store', $this->order()), ['damage_type_id' => $type->id, 'item_description' => 'Shirt', 'description' => str_repeat('x', 2001)])
            ->assertSessionHasErrors('description');
    }

    public function test_the_terminal_refuses_long_order_notes_and_huge_extra_charges(): void
    {
        $customer = Customer::factory()->create();
        $package = LaundryPackage::factory()->create(['base_price' => 100]);

        $terminal = fn () => Livewire::test('laundry-terminal', ['customerId' => $customer->id])
            ->set('selectedPackageId', (string) $package->id)->call('addPackage')
            ->set('paymentTiming', 'pay_on_pickup');

        $terminal()->set('notes', str_repeat('x', 256))->call('submitOrder')->assertHasErrors(['notes' => 'max']);
        $terminal()->set('walkInExtraCharge', 50_000_000)->call('submitOrder')->assertHasErrors('walkInExtraCharge');

        $this->assertSame(0, $customer->orders()->count());
    }
}
