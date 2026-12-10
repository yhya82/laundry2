<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentsExpensesRedesignTest extends TestCase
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

    public function test_payments_page_has_summary_tiles_and_period(): void
    {
        $this->get(route('payments.index'))
            ->assertOk()
            ->assertSee('data-payment-summary', false)
            ->assertSee('Taken today')
            ->assertSee('data-payment-tiles', false)
            ->assertSee('data-tile="wave"', false)
            ->assertSee('data-tile="refunds"', false)
            ->assertSee('data-payment-when', false);

        $this->get(route('payments.index', ['tile' => 'cash', 'when' => 'today']))
            ->assertOk()
            ->assertSee('Showing <strong class="text-ink">Cash</strong> · Today', false);
    }

    private function expense(ExpenseCategory $category, string $description, float $amount, string $date): Expense
    {
        return Expense::create([
            'expense_category_id' => $category->id,
            'description' => $description,
            'amount' => $amount,
            'expense_date' => $date,
            'recorded_by' => $this->admin->id,
        ]);
    }

    public function test_expenses_page_has_month_summary_tiles_and_edit(): void
    {
        $soap = ExpenseCategory::create(['name' => 'Detergent']);
        $power = ExpenseCategory::create(['name' => 'Electricity']);
        $this->expense($soap, 'Omo 10 kg', 2400, now()->toDateString());
        $this->expense($power, 'Cash power', 1000, now()->subMonthNoOverflow()->startOfMonth()->toDateString());

        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('data-expense-summary', false)
            ->assertSee('GMD 2,400.00')
            ->assertSee('140% more than last month')
            ->assertSee('data-where-bar', false)
            ->assertSee('data-tile="'.$soap->id.'"', false)
            ->assertSee('data-new-expense', false)
            ->assertSee('expense-edit-', false)
            ->assertSee($this->admin->name);

        $this->get(route('expenses.index', ['range' => 'month']))
            ->assertOk()
            ->assertSee('Omo 10 kg')
            ->assertDontSee('Cash power');

        $this->get(route('expenses.index', ['category' => $power->id]))
            ->assertOk()
            ->assertSee('Cash power')
            ->assertDontSee('Omo 10 kg');
    }
}
