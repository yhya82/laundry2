<?php

namespace Tests\Feature;

use App\Models\LoginEvent;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * My profile: navy header, details card edited in place, password card with
 * expiry and a pop-up form, Light/Dark tiles and my recent sign-ins.
 */
class MyProfileRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->user = User::factory()->create(['name' => 'Binta Sanneh', 'email' => 'binta@example.com']);
        $this->user->syncRoles(['Laundry']);
    }

    public function test_the_page_has_every_card_in_order(): void
    {
        $this->actingAs($this->user)->get('/profile')
            ->assertOk()
            ->assertSeeInOrder(['data-me-header', 'BS', 'Binta Sanneh', 'Laundry', 'Last sign-in', 'Password',
                'data-me-details', 'Edit my details', 'data-me-password', 'Change password',
                'data-me-theme', 'data-theme-tile="light"', 'data-theme-tile="dark"', 'data-me-logins', 'data-me-password-modal'], false)
            ->assertDontSee('Delete Account');
    }

    public function test_recent_sign_ins_are_only_mine(): void
    {
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
        LoginEvent::create(['user_id' => $this->user->id, 'email' => $this->user->email, 'event' => 'login', 'ip_address' => '41.223.8.12', 'user_agent' => $chrome]);
        LoginEvent::create(['user_id' => $this->user->id, 'email' => $this->user->email, 'event' => 'failed', 'ip_address' => '197.255.3.40']);
        LoginEvent::create(['user_id' => User::factory()->create()->id, 'email' => 'x@example.com', 'event' => 'login', 'ip_address' => '10.9.9.9']);

        $this->actingAs($this->user)->get('/profile')
            ->assertSee('Chrome · Windows')
            ->assertSee('41.223.8.12')
            ->assertSee('197.255.3.40')
            ->assertSee('Failed')
            ->assertDontSee('10.9.9.9')
            ->assertViewHas('lastLogin', fn ($t) => $t !== null);
    }

    public function test_a_failed_password_change_reopens_the_pop_up(): void
    {
        $this->actingAs($this->user)->from('/profile')->put('/password', [
            'current_password' => 'wrong', 'password' => 'x', 'password_confirmation' => 'x',
        ])->assertRedirect('/profile');

        $this->actingAs($this->user)->get('/profile')->assertSee('pwOpen: true', false);
    }

    public function test_a_failed_details_save_reopens_the_fields(): void
    {
        $this->actingAs($this->user)->from('/profile')->patch('/profile', ['name' => '', 'email' => 'binta@example.com'])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->user)->get('/profile')->assertSee('editing: true', false);
    }
}
