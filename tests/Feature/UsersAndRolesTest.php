<?php

namespace Tests\Feature;

use App\Models\LoginEvent;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Complements SecurityRegressionTest, which covers the privilege-escalation
 * guards -- this covers the ordinary, non-adversarial paths through the same
 * controller.
 */
class UsersAndRolesTest extends TestCase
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

    public function test_a_new_staff_user_can_be_created_with_a_role(): void
    {
        $response = $this->post(route('users.store'), [
            'name' => 'New Staff',
            'email' => 'newstaff@example.com',
            'phone' => '835123456',
            'password' => 'a-reasonably-long-password',
            'password_confirmation' => 'a-reasonably-long-password',
            'roles' => ['Laundry'],
        ]);
        $response->assertSessionDoesntHaveErrors();

        $user = User::where('email', 'newstaff@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('Laundry'));
        $this->assertTrue($user->is_active, 'A newly created user should default to active.');
    }

    public function test_a_weak_password_is_rejected_on_user_creation(): void
    {
        $response = $this->post(route('users.store'), [
            'name' => 'Weak Pw',
            'email' => 'weak@example.com',
            'password' => '1234567', // 7 chars, under Password::defaults()' 8-char minimum
            'password_confirmation' => '1234567',
            'roles' => ['Laundry'],
        ]);
        $response->assertSessionHasErrors('password');
        $this->assertNull(User::where('email', 'weak@example.com')->first());
    }

    public function test_a_user_cannot_be_created_without_at_least_one_role(): void
    {
        $response = $this->post(route('users.store'), [
            'name' => 'No Role',
            'email' => 'norole@example.com',
            'password' => 'a-reasonably-long-password',
            'password_confirmation' => 'a-reasonably-long-password',
            'roles' => [],
        ]);
        $response->assertSessionHasErrors('roles');
    }

    public function test_a_user_can_be_deactivated_and_reactivated(): void
    {
        $staff = User::factory()->create();
        $staff->syncRoles(['Laundry']);

        $this->post(route('users.toggleActive', $staff));
        $this->assertFalse($staff->fresh()->is_active);

        $this->post(route('users.toggleActive', $staff));
        $this->assertTrue($staff->fresh()->is_active);
    }

    public function test_deactivating_a_user_signs_them_out_of_every_device_and_logs_it(): void
    {
        $staff = User::factory()->create();
        $staff->syncRoles(['Laundry']);
        $token = $staff->remember_token;
        foreach (['a', 'b'] as $id) {
            DB::table('sessions')->insert(['id' => 'sess-'.$id, 'user_id' => $staff->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        }

        $this->post(route('users.toggleActive', $staff))
            ->assertSessionHas('status', "{$staff->name} was deactivated and signed out of all devices (2 active).");

        $this->assertSame(0, DB::table('sessions')->where('user_id', $staff->id)->count());
        $this->assertNotSame($token, $staff->fresh()->remember_token);
        $this->assertDatabaseHas('login_events', ['event' => 'sessions_revoked', 'user_id' => $staff->id, 'actor_id' => $this->admin->id, 'reason' => 'deactivated']);

        // Re-activating doesn't sign anyone out or log a revoke.
        $this->post(route('users.toggleActive', $staff))->assertSessionHas('status', "{$staff->name} was activated.");
        $this->assertSame(1, LoginEvent::where('event', 'sessions_revoked')->count());
    }

    public function test_the_users_list_has_edit_password_and_deactivate_actions_but_not_on_your_own_row(): void
    {
        $staff = User::factory()->create(['name' => 'Fatou Jallow']);
        $staff->syncRoles(['Laundry']);

        $html = $this->get(route('users.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Edit Fatou Jallow"', $html);
        $this->assertStringContainsString('aria-label="Edit your details"', $html);
        $this->assertStringContainsString('aria-label="Deactivate Fatou Jallow"', $html);
        $this->assertStringNotContainsString('aria-label="Deactivate '.$this->admin->name.'"', $html);
        $this->assertStringContainsString('return confirm(', $html);
        $this->assertStringContainsString('user-edit-'.$staff->id, $html);
    }

    public function test_a_failed_edit_reopens_only_that_users_form_with_its_errors(): void
    {
        $staff = User::factory()->create();
        $other = User::factory()->create();

        $this->from(route('users.index'))
            ->put(route('users.update', $staff), ['name' => '', 'email' => $other->email, 'phone' => '835123456'])
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrorsIn("editUser{$staff->id}", ['name', 'email']);

        $this->put(route('users.update', $staff), ['name' => 'Renamed', 'email' => 'renamed@example.com', 'phone' => '5123456'])
            ->assertSessionHasNoErrors();
        $this->assertSame('+220835123456', $staff->fresh()->phone);
    }

    public function test_the_profile_shows_details_cards_and_a_password_modal(): void
    {
        $staff = User::factory()->create(['must_change_password' => true]);
        $staff->syncRoles(['Laundry']);
        LoginEvent::record('login', ['user_id' => $staff->id, 'email' => $staff->email]);

        $this->get(route('users.show', $staff))
            ->assertOk()
            ->assertSee('aria-label="Edit details"', false)
            ->assertSee('aria-label="Edit roles"', false)
            ->assertSee('Last sign-in')
            ->assertSee('Temporary: must be changed at next sign-in')
            ->assertSee('Signed-in devices')
            ->assertSee('sess_user='.$staff->id, false)
            ->assertSee('pwOpen = true', false)
            ->assertSee(route('users.setPassword', $staff), false)
            ->assertSee(route('audit.index', ['user' => $staff->id]), false)
            ->assertDontSee('causer_id', false);
    }

    public function test_a_non_admin_manager_gets_no_password_button_on_the_profile(): void
    {
        $manager = User::factory()->create();
        Role::create(['name' => 'Manager', 'guard_name' => 'web'])->givePermissionTo('users.manage');
        $manager->syncRoles(['Manager']);
        $staff = User::factory()->create();

        $this->actingAs($manager)->get(route('users.show', $staff))
            ->assertOk()
            ->assertDontSee('pwOpen = true', false)
            ->assertDontSee(route('users.setPassword', $staff), false);
    }

    public function test_an_admin_cannot_deactivate_their_own_account(): void
    {
        $response = $this->post(route('users.toggleActive', $this->admin));
        $response->assertSessionHasErrors('user');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_a_deactivated_users_session_is_terminated_on_their_next_request(): void
    {
        $staff = User::factory()->create();
        $staff->syncRoles(['Laundry']);

        $this->post(route('users.toggleActive', $staff)); // as the admin, deactivating $staff

        // actingAs() uses whatever's already loaded on this instance --
        // $staff was fetched before the toggle, so it's still is_active=true
        // in memory even though the DB row just flipped. Same instance-vs-DB
        // trap fixed in EnsureUserIsActive during the security review.
        $this->actingAs($staff->fresh());
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_new_role_can_be_created_and_given_permissions(): void
    {
        $response = $this->post(route('roles.store'), ['name' => 'Supervisor']);
        $response->assertSessionDoesntHaveErrors();

        $role = Role::where('name', 'Supervisor')->first();
        $this->assertNotNull($role);

        $response = $this->put(route('roles.permissions.update', $role), [
            'permissions' => ['orders.view', 'orders.manage'],
        ]);
        $response->assertSessionDoesntHaveErrors();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('orders.view'));
        $this->assertTrue($role->hasPermissionTo('orders.manage'));
        $this->assertFalse($role->hasPermissionTo('users.manage'));
    }

    public function test_the_admin_role_cannot_have_users_manage_removed(): void
    {
        $adminRole = Role::where('name', 'Admin')->first();

        $response = $this->put(route('roles.permissions.update', $adminRole), [
            'permissions' => ['orders.view'], // omits users.manage
        ]);
        $response->assertSessionHasErrors('permissions');

        $adminRole->refresh();
        $this->assertTrue($adminRole->hasPermissionTo('users.manage'), 'Removing users.manage from Admin would lock every administrator out with no way back.');
    }

    public function test_an_admin_cannot_remove_their_own_last_role(): void
    {
        $response = $this->put(route('users.roles.update', $this->admin), ['roles' => []]);
        $response->assertSessionHasErrors('roles');

        $this->assertTrue($this->admin->fresh()->hasRole('Admin'));
    }
}
