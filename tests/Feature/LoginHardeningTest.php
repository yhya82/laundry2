<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordingNotPwnedVerifier;
use App\Support\SecurityPolicy;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 2 of the security plan: one "Invalid credentials." answer for every
 * kind of failed sign-in, real lockouts, throttled auth pages, a neutral
 * forgot-password page, and the password policy applied everywhere.
 */
class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionsAndRolesSeeder::class);
    }

    protected function security(string $key, string $value, string $type = 'integer'): void
    {
        Setting::set("security.{$key}", $value, 'security', $type);
    }

    // ---- One answer for every failure -------------------------------------

    public function test_unknown_email_wrong_password_and_deactivated_all_get_identical_answers(): void
    {
        User::factory()->create(['email' => 'real@laundry.test', 'password' => 'Correct-horse-9']);
        User::factory()->create(['email' => 'gone@laundry.test', 'password' => 'Correct-horse-9', 'is_active' => false]);

        $answers = [];
        foreach (['nobody@laundry.test' => 'whatever', 'real@laundry.test' => 'wrong-one', 'gone@laundry.test' => 'Correct-horse-9'] as $email => $password) {
            $this->post('/login', ['email' => $email, 'password' => $password]);
            $errors = session('errors')->getBag('default');
            $answers[$email] = [$errors->first('login'), $errors->first('login_fields'), $errors->first('login_hint')];
            $this->flushSession();
        }

        $this->assertSame(['Invalid credentials.', 'invalid', '4 attempts left before lockout.'], $answers['nobody@laundry.test']);
        $this->assertSame($answers['nobody@laundry.test'], $answers['real@laundry.test']);
        $this->assertSame($answers['nobody@laundry.test'], $answers['gone@laundry.test']);
        $this->assertGuest();

        // The real reasons are still in the Admin-only log.
        $this->assertDatabaseHas('login_events', ['email' => 'nobody@laundry.test', 'reason' => 'unknown_email']);
        $this->assertDatabaseHas('login_events', ['email' => 'real@laundry.test', 'reason' => 'wrong_password']);
        $this->assertDatabaseHas('login_events', ['email' => 'gone@laundry.test', 'reason' => 'deactivated']);
    }

    public function test_an_unknown_email_still_does_a_password_check_so_it_takes_the_same_time(): void
    {
        Hash::spy();

        $this->post('/login', ['email' => 'nobody@laundry.test', 'password' => 'whatever']);

        Hash::shouldHaveReceived('check')->once();
    }

    public function test_a_failed_sign_in_shows_the_message_under_the_fields_which_turn_red_and_shake(): void
    {
        $this->from('/login')->post('/login', ['email' => 'nobody@laundry.test', 'password' => 'x']);
        $html = $this->get('/login')->getContent();

        // The message sits AFTER the password field, not in a box at the top.
        $this->assertGreaterThan(strpos($html, 'id="password"'), strpos($html, 'data-login-error'));
        $this->assertStringContainsString('Invalid credentials.', $html);
        $this->assertStringContainsString('4 attempts left before lockout.', $html);
        $this->assertStringNotContainsString('minute', $html, 'the attempts line must not mention a time');

        // Both fields are red (marked invalid) and shake; the message animates in.
        $this->assertSame(2, substr_count($html, 'aria-invalid="true"'));
        $this->assertSame(2, substr_count($html, 'motion-safe:animate-shake'));
        $this->assertStringContainsString('motion-safe:animate-error-in', $html);
        $this->assertStringContainsString('role="alert"', $html);

        $this->assertStringContainsString('Forgot your password?', $html);
        $this->assertStringContainsString('Caps Lock is on', $html); // the live warning under the field
    }

    public function test_the_lock_message_says_how_long_and_sits_under_the_fields_too(): void
    {
        $this->security('lockout_attempts', '3');
        $this->security('lockout_minutes', '10');
        foreach (range(1, 3) as $i) {
            $this->from('/login')->post('/login', ['email' => 'nobody@laundry.test', 'password' => "x{$i}"]);
        }

        $this->get('/login')
            ->assertSee('Too many failed attempts.')
            ->assertSee('Try again in 10 minutes or ask an Admin.')
            ->assertSee('data-login-error', false)
            ->assertSee('motion-safe:animate-shake', false);
    }

    public function test_too_many_sign_in_requests_return_to_the_form_instead_of_a_429_page(): void
    {
        foreach (range(1, 30) as $i) {
            $this->post('/login', ['email' => "a{$i}@laundry.test", 'password' => 'x']);
        }

        $this->post('/login', ['email' => 'last@laundry.test', 'password' => 'x'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['login' => 'Too many attempts.', 'login_hint' => 'Try again in a minute or ask an Admin.']);

        $this->get('/login')->assertSee('data-login-error', false)->assertSee('Too many attempts.');
    }

    // ---- Lockouts ----------------------------------------------------------

    public function test_one_device_spraying_many_emails_is_paused(): void
    {
        foreach (range(1, 30) as $i) {
            $this->post('/login', ['email' => "spray{$i}@laundry.test", 'password' => 'Summer2026!']);
        }

        $user = User::factory()->create(['password' => 'Correct-horse-9']);
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'Correct-horse-9']);

        // Stopped either by the request throttle ("Too many attempts.") or
        // the device lockout ("Too many failed attempts.").
        $this->assertContains(
            session('errors')?->first('login'),
            ['Too many attempts.', 'Too many failed attempts.'],
            'a device that failed 30 times across different emails was let straight in'
        );
        $this->assertGuest();
    }

    public function test_the_device_lockout_applies_even_below_the_request_throttle(): void
    {
        // 30 failures spread so the per-minute request throttle never trips.
        foreach (range(1, 30) as $i) {
            $this->post('/login', ['email' => "spray{$i}@laundry.test", 'password' => 'x']);
            if ($i % 25 === 0) {
                $this->travel(61)->seconds();
            }
        }

        $user = User::factory()->create(['password' => 'Correct-horse-9']);
        $this->post('/login', ['email' => $user->email, 'password' => 'Correct-horse-9'])
            ->assertSessionHasErrors(['login' => 'Too many failed attempts.']);
        $this->assertGuest();
    }

    public function test_an_account_locks_after_twice_the_limit_from_any_devices(): void
    {
        $this->security('lockout_attempts', '3'); // account lock = 6
        $user = User::factory()->create(['password' => 'Correct-horse-9']);

        foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
            foreach (range(1, 3) as $i) {
                $this->withServerVariables(['REMOTE_ADDR' => $ip])
                    ->post('/login', ['email' => $user->email, 'password' => "wrong-{$i}"]);
            }
        }

        // A third device with the RIGHT password is still refused.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])
            ->post('/login', ['email' => $user->email, 'password' => 'Correct-horse-9'])
            ->assertSessionHasErrors(['login' => 'Too many failed attempts.']);
        $this->assertGuest();
    }

    public function test_a_successful_sign_in_clears_the_account_counter(): void
    {
        $this->security('lockout_attempts', '3');
        $user = User::factory()->create(['password' => 'Correct-horse-9']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $user->email, 'password' => 'Correct-horse-9']);
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['login_hint' => '2 attempts left before lockout.']);
    }

    // ---- Throttles ---------------------------------------------------------

    public function test_the_sign_in_pages_are_throttled(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/forgot-password', ['email' => "a{$i}@laundry.test"])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'a6@laundry.test'])->assertStatus(429);

        $user = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->actingAs($user)->post('/confirm-password', ['password' => "guess-{$i}"]);
        }
        $this->actingAs($user)->post('/confirm-password', ['password' => 'guess-6'])->assertStatus(429);
    }

    // ---- Forgot password ---------------------------------------------------

    public function test_forgot_password_gives_one_answer_and_only_mails_active_accounts(): void
    {
        Notification::fake();
        $active = User::factory()->create();
        $gone = User::factory()->create(['is_active' => false]);

        foreach ([$active->email, $gone->email, 'nobody@laundry.test'] as $email) {
            $this->post('/forgot-password', ['email' => $email])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', PasswordResetLinkController::NEUTRAL_STATUS);
        }

        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertNotSentTo($gone, ResetPassword::class);
    }

    // ---- Password policy ---------------------------------------------------

    public function test_a_password_below_a_tightened_policy_must_be_changed_after_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'shortpass1']); // 10 characters
        $this->security('password_min_length', '12');

        $this->post('/login', ['email' => $user->email, 'password' => 'shortpass1']);
        $this->assertAuthenticatedAs($user);

        $this->get('/dashboard')->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk()->assertSee('The password rules have been made stronger since you set yours.');

        $this->put(route('password.change.update'), [
            'current_password' => 'shortpass1',
            'password' => 'A-much-longer-pass-2026',
            'password_confirmation' => 'A-much-longer-pass-2026',
        ])->assertRedirect(route('dashboard'));

        $this->get('/dashboard')->assertOk();
    }

    public function test_a_compliant_password_signs_straight_in(): void
    {
        $user = User::factory()->create(['password' => 'Plenty-long-2026']);

        $this->post('/login', ['email' => $user->email, 'password' => 'Plenty-long-2026']);

        $this->get('/dashboard')->assertOk();
    }

    public function test_passwords_longer_than_72_bytes_are_refused(): void
    {
        $user = User::factory()->create(['password' => 'Current-pass-1']);

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Current-pass-1',
            'password' => str_repeat('a', 70).'é1', // 70 + 2 bytes + 1 = 73 bytes, 72 characters
            'password_confirmation' => str_repeat('a', 70).'é1',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_the_live_checklist_shows_the_length_limit(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertSee('No more than 72 characters');
    }

    public function test_the_security_center_says_when_the_breach_check_was_skipped(): void
    {
        $this->security('password_block_breached', 'true', 'boolean');
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

        validator(['p' => 'Anything-2026'], ['p' => [SecurityPolicy::passwordRule()]])->passes();

        $this->assertSame('skipped', RecordingNotPwnedVerifier::status()['state']);

        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);
        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'security']))
            ->assertSee('Breach check skipped: no internet');
    }

    // ---- Seeded admin ------------------------------------------------------

    public function test_the_seeded_admin_password_must_meet_the_policy_and_is_temporary(): void
    {
        // ADMIN_SEED_PASSWORD reaches the seeder through config/laundry.php.
        config(['laundry.seed_admin.password' => 'weak']);
        try {
            $this->seed(AdminUserSeeder::class);
            $this->fail('A weak seed password was accepted.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not meet the password policy', $e->getMessage());
        }

        config(['laundry.seed_admin.password' => 'Strong-seed-pass-2026']);
        $this->seed(AdminUserSeeder::class);

        $this->assertTrue((bool) User::where('email', 'admin@laundry.test')->value('must_change_password'));
    }

    // ---- Expired page ------------------------------------------------------

    public function test_an_expired_login_page_explains_itself_instead_of_419(): void
    {
        // Simulate the token check failing on the login form.
        Route::post('/login', fn () => throw new TokenMismatchException)->middleware('web');

        $this->post('/login', ['email' => 'awa@laundry.test', 'password' => 'x'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('login_expired', true);

        $this->get('/login')->assertSee('This page was open too long.');
    }
}
