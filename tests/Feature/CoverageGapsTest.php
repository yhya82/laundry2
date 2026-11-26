<?php

namespace Tests\Feature;

use App\Events\OrderStatusChanged;
use App\Events\PaymentReceived;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\BalanceSettler;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 6: the tests that were missing from the audit's list -- the
 * permission matrix across EVERY route, reset-token edge cases, CSRF,
 * store-credit and damage-workflow invariants, audit triggers, events,
 * notifications, revenue totals, and the console commands.
 */
class CoverageGapsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['Admin']);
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

    // ---- The permission matrix, generated from the route list ---------------

    /**
     * Every route guarded by a permission or role, called by a signed-in
     * user who has NO roles: each must answer 403. New routes are covered
     * automatically -- forgetting the permission middleware fails here.
     */
    public function test_every_permission_gated_route_refuses_a_user_with_no_permissions(): void
    {
        $nobody = User::factory()->create();
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $gated = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && preg_match('/(^permission:|^role:|PermissionMiddleware|RoleMiddleware)/', $m));
            if (! $gated || $route->parameterNames() !== []) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $status = $this->actingAs($nobody)->call($method, '/'.ltrim($route->uri(), '/'))->getStatusCode();
                $this->assertSame(403, $status, "{$method} /{$route->uri()} let a user with no permissions through ({$status}).");
                $checked++;
            }
        }

        $this->assertGreaterThan(20, $checked, 'the route scan found suspiciously few routes');
    }

    public function test_every_signed_in_page_sends_guests_to_login(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== []
                || ! collect($route->gatherMiddleware())->contains(fn ($m) => $m === 'auth' || $m === Authenticate::class)) {
                continue;
            }

            $this->get('/'.ltrim($route->uri(), '/'))->assertRedirect('/login');
        }
    }

    public function test_csrf_protection_is_on_for_web_routes(): void
    {
        $this->assertContains(ValidateCsrfToken::class, app('router')->getMiddlewareGroups()['web']);
    }

    public function test_the_terminal_component_itself_refuses_users_without_terminal_use(): void
    {
        $nobody = User::factory()->create();

        Livewire::actingAs($nobody)->test('laundry-terminal')->assertForbidden();
    }

    // ---- Password reset tokens ----------------------------------------------

    public function test_an_expired_reset_token_is_refused(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Brand-new-pass-2026', 'password_confirmation' => 'Brand-new-pass-2026'])
            ->assertSessionHasErrors('email');
    }

    public function test_a_reset_token_works_only_once(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $data = ['token' => $token, 'email' => $user->email, 'password' => 'Brand-new-pass-2026', 'password_confirmation' => 'Brand-new-pass-2026'];

        $this->post('/reset-password', $data)->assertSessionHasNoErrors();
        $this->post('/reset-password', ['password' => 'Another-pass-2026', 'password_confirmation' => 'Another-pass-2026'] + $data)
            ->assertSessionHasErrors('email');
    }

    // ---- Money invariants ---------------------------------------------------

    public function test_store_credit_can_never_go_negative(): void
    {
        $customer = Customer::factory()->create();
        $customer->creditTransactions()->create(['type' => 'credit', 'amount' => 50, 'created_by' => $this->admin->id]);

        $this->expectException(QueryException::class);
        $customer->creditTransactions()->create(['type' => 'debit', 'amount' => 80, 'created_by' => $this->admin->id]);
    }

    public function test_pay_balance_spends_store_credit_and_cash_oldest_debt_first(): void
    {
        $this->actingAs($this->admin);
        $customer = Customer::factory()->create();
        $customer->creditTransactions()->create(['type' => 'credit', 'amount' => 100, 'created_by' => $this->admin->id]);
        $old = $this->order(80, $customer);
        \DB::table('orders')->where('id', $old->id)->update(['created_at' => now()->subDays(10)]);
        $new = $this->order(150, $customer);

        $result = app(BalanceSettler::class)->settle($customer->fresh(), ['amount' => 100, 'credit_applied' => 100, 'method' => 'cash']);

        $this->assertSame(200.0, $result['paid']);
        $this->assertSame(0.0, $old->fresh()->balanceDue());
        $this->assertSame(30.0, $new->fresh()->balanceDue());
        $this->assertEquals(0, $customer->fresh()->store_credit_balance);
    }

    public function test_revenue_counts_a_partially_refunded_payment_only_once_refunds_are_taken_off(): void
    {
        $this->actingAs($this->admin);
        $order = $this->order(200);
        $this->post(route('orders.payments.record', $order), ['amount' => 200, 'method' => 'cash']);
        Payment::first()->refunds()->create(['amount' => 50, 'reason' => 'Partial', 'refunded_by' => $this->admin->id]);

        $this->get('/reports?period=all')->assertOk()->assertViewHas('revenueTotal', fn ($total) => (float) $total === 150.0);

        // The dashboard's revenue tiles agree.
        $this->get('/dashboard')->assertOk()->assertViewHas('todayRevenue', fn ($total) => (float) $total === 150.0);

        // The export shows the refund and the net figure.
        $csv = $this->get('/reports/export/revenue?period=all')->streamedContent();
        $this->assertStringContainsString('Amount,Refunded,Net', $csv);
        $this->assertStringContainsString('200.00,50.00,150.00', $csv);
    }

    // ---- Workflows ---------------------------------------------------------

    public function test_damage_reports_cannot_skip_review_steps(): void
    {
        $this->actingAs($this->admin);
        $record = DamageRecord::create([
            'order_id' => $this->order()->id, 'damage_type_id' => DamageType::factory()->create()->id,
            'item_description' => 'Shirt', 'reported_by' => $this->admin->id,
        ]);

        // A rejected report is final: it can't be brought back and approved.
        $this->post(route('damage.transition', $record), ['status' => 'rejected'])->assertSessionHasNoErrors();
        $this->post(route('damage.transition', $record), ['status' => 'approved'])->assertSessionHasErrors();
        $this->assertSame('rejected', $record->fresh()->status);

        // And a made-up status is never accepted.
        $other = DamageRecord::create([
            'order_id' => $this->order()->id, 'damage_type_id' => DamageType::factory()->create()->id,
            'item_description' => 'Trousers', 'reported_by' => $this->admin->id,
        ]);
        $this->post(route('damage.transition', $other), ['status' => 'resolved'])->assertSessionHasErrors();
        $this->assertSame('pending_review', $other->fresh()->status);
    }

    public function test_money_and_status_events_are_broadcast(): void
    {
        Event::fake([PaymentReceived::class, OrderStatusChanged::class]);
        $this->actingAs($this->admin);
        $order = $this->order(100);

        $this->post(route('orders.payments.record', $order), ['amount' => 100, 'method' => 'cash']);
        Event::assertDispatched(PaymentReceived::class);

        $this->post(route('orders.cancel', $order), ['cancellation_reason' => 'x', 'refund_method' => 'cash']);
        Event::assertDispatched(OrderStatusChanged::class);
    }

    public function test_a_disabled_notification_channel_sends_nothing(): void
    {
        Setting::set('notification.sms_enabled', 'false', 'notification', 'boolean');
        Log::spy();

        $sent = app(NotificationDispatcher::class)->toCustomer(Customer::factory()->create(), 'sms', 'Ready', 'Your order is ready');

        $this->assertNotNull($sent->sent_at);
        Log::shouldHaveReceived('info')->with('Notification[sms] skipped -- disabled in Settings.');
    }

    // ---- Audit trail -------------------------------------------------------

    public function test_database_triggers_write_the_audit_trail_with_before_and_after(): void
    {
        $this->actingAs($this->admin);
        $customer = Customer::factory()->create(['full_name' => 'Before Name']);
        $customer->update(['full_name' => 'After Name']);

        $created = ActivityLog::where('subject_type', Customer::class)->where('subject_id', $customer->id)->where('description', 'like', 'created%')->first();
        $updated = ActivityLog::where('subject_type', Customer::class)->where('subject_id', $customer->id)->where('description', 'like', 'updated%')->latest('id')->first();

        $this->assertNotNull($created, 'creating a customer wrote no audit row');
        $this->assertNotNull($updated, 'updating a customer wrote no audit row');
        $this->assertSame('Before Name', $updated->properties['old']['full_name'] ?? null);
        $this->assertSame('After Name', $updated->properties['new']['full_name'] ?? null);
    }

    // ---- Console commands ----------------------------------------------------

    public function test_the_phone_number_migration_previews_then_converts_old_numbers(): void
    {
        $customer = Customer::factory()->create();
        \DB::table('customers')->where('id', $customer->id)->update(['phone' => '+2205190199']);

        $this->artisan('pos:migrate-phone-numbers', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('+2205190199', $customer->fresh()->phone, 'a dry run changed data');

        // A real run must name who the audit rows are attributed to.
        $this->artisan('pos:migrate-phone-numbers')->assertFailed();
        $this->assertSame('+2205190199', $customer->fresh()->phone);

        $this->artisan('pos:migrate-phone-numbers', ['--user' => $this->admin->id])->assertSuccessful();
        $this->assertSame('+220835190199', $customer->fresh()->phone);
    }

    public function test_the_health_monitor_runs_cleanly(): void
    {
        $this->artisan('health:monitor')->assertSuccessful();
    }
}
