<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Audit log's When · Who · What changed · Where table, and the Settings
 * side menu with switches, receipt preview and backup status.
 */
class AuditSettingsRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->syncRoles(['Admin']);
    }

    public function test_audit_rows_say_what_changed_and_where(): void
    {
        $customer = Customer::factory()->create(['full_name' => 'Awa Touray']);
        $customer->update(['email' => 'awa@example.com']);

        $this->actingAs($this->admin)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('data-audit-log', false)
            ->assertSee('data-audit-tabs', false)
            ->assertSee('data-audit-where', false)
            ->assertSee('What changed')
            ->assertSee('Kind of change')
            ->assertSee('Edited the customer')
            ->assertSee('Awa Touray')
            ->assertSee(route('customers.show', $customer), false)
            ->assertSee('awa@example.com')
            ->assertSee('Admin'); // the person's role under their name
    }

    public function test_setting_changes_read_as_the_setting_itself(): void
    {
        $setting = Setting::create(['group' => 'order', 'key' => 'order.max_discount_percent', 'value' => '10', 'type' => 'integer']);
        $setting->update(['value' => '15']);

        $this->actingAs($this->admin)->get(route('audit.index', ['module' => 'Settings']))
            ->assertOk()
            ->assertSee('Max discount percent')
            ->assertSee('Edited the setting')
            ->assertDontSee('order.max_discount_percent');
    }

    public function test_when_buttons_light_up_the_chosen_range(): void
    {
        $this->actingAs($this->admin)->get(route('audit.index', ['from' => now()->subDays(6)->toDateString()]))
            ->assertOk()
            ->assertSee('data-audit-when', false)
            ->assertSeeInOrder(['aria-pressed="true"', '7 days'], false);
    }

    public function test_settings_has_a_side_menu_switches_and_previews(): void
    {
        $this->actingAs($this->admin)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('data-settings-menu', false)
            ->assertSee('data-section="security"', false)
            ->assertSee('data-switch="allow_new_signups"', false)
            ->assertSee('role="switch"', false)
            ->assertSee('data-receipt-preview', false)
            ->assertSee('data-backup-status', false)
            ->assertSee('No backups yet')
            ->assertSee('Save General settings')
            ->assertSee('data-sec-score', false);
    }

    public function test_switches_still_save_on_and_off(): void
    {
        $this->actingAs($this->admin)->put(route('settings.update'), ['group' => 'payment'])->assertRedirect();
        $this->assertSame('false', Setting::where('key', 'payment.store_credit_enabled')->value('value'));

        $this->put(route('settings.update'), ['group' => 'payment', 'store_credit_enabled' => '1'])->assertRedirect();
        $this->assertSame('true', Setting::where('key', 'payment.store_credit_enabled')->value('value'));
    }
}
